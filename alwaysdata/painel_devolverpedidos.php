<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: login.php");
    exit();
}

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: catalogo.php");
    exit();
}

require_once __DIR__ . "/config.php";
require_once __DIR__ . "/historico_pedido_funcoes.php";

// Escapa o texto antes de mostrar na tela
if (!function_exists('h')) {
    function h($valor) {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

// Formata datas como DD/MM/AAAA (ou "—" quando estiver vazia)
if (!function_exists('dataBR')) {
    function dataBR($data) {
        if (empty($data) || strpos((string)$data, '0000-00-00') === 0) {
            return "—";
        }
        return date('d/m/Y', strtotime($data));
    }
}

/*
 * CONDIÇÕES DE DEVOLUÇÃO
 *
 * true  = os itens voltam automaticamente ao estoque
 * false = o estoque NÃO é reposto automaticamente (item danificado ou
 *         faltando): o administrador ajusta manualmente depois.
 *
 * Para repor o estoque em todos os casos, troque tudo para true.
 */
$CONDICOES = [
    'Perfeito estado' => true,
    'Pequenos danos'  => true,
    'Danos graves'    => false,
    'Faltando itens'  => false,
];

$mensagem = "";
$tipoMensagem = "";

switch ($_GET["sucesso"] ?? "") {

    case "devolvido":
        $mensagem = "Devolução registrada e estoque atualizado!";
        $tipoMensagem = "sucesso";
        break;

    case "devolvido_sem_estoque":
        $mensagem = "Devolução registrada. Como há danos ou itens faltando, o estoque NÃO foi reposto automaticamente: ajuste-o manualmente.";
        $tipoMensagem = "aviso";
        break;
}


/*
 * REGISTRAR DEVOLUÇÃO
 * RETIRADO -> DEVOLVIDO (+ reposição de estoque, quando for o caso)
 */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $idPedido   = intval($_POST["idpedido"] ?? 0);
    $condicao   = $_POST["condicao"] ?? "";
    $observacao = trim($_POST["observacao"] ?? "");

    if ($idPedido <= 0 || !array_key_exists($condicao, $CONDICOES)) {

        $mensagem = "Dados da devolução inválidos.";
        $tipoMensagem = "erro";

    } else {

        mysqli_begin_transaction($conexao);

        try {

            /*
             * Trava o pedido para que ninguém registre a mesma
             * devolução duas vezes.
             */
            $stmt = mysqli_prepare(
                $conexao,
                "SELECT STATUSPEDIDO, OBSERVACOES
                 FROM PEDIDO
                 WHERE IDPEDIDO = ?
                 FOR UPDATE"
            );
            mysqli_stmt_bind_param($stmt, "i", $idPedido);
            mysqli_stmt_execute($stmt);
            $pedidoAtual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$pedidoAtual || strcasecmp($pedidoAtual["STATUSPEDIDO"], "RETIRADO") !== 0) {
                throw new Exception("Este pedido não está aguardando devolução.");
            }

            // Preserva os dados enquanto o pedido ainda estava retirado.
            garantirHistoricoInicialPedido($conexao, $idPedido);

            $voltaAoEstoque = $CONDICOES[$condicao];

            if ($voltaAoEstoque) {

                $stmt = mysqli_prepare(
                    $conexao,
                    "SELECT IDCOMP, QUANTIDADE FROM PEDIDO_COMP WHERE IDPEDIDO = ?"
                );
                mysqli_stmt_bind_param($stmt, "i", $idPedido);
                mysqli_stmt_execute($stmt);
                $resItens = mysqli_stmt_get_result($stmt);

                $itens = [];
                while ($item = mysqli_fetch_assoc($resItens)) {
                    $itens[] = $item;
                }
                mysqli_stmt_close($stmt);

                foreach ($itens as $item) {

                    $idComp     = (int)$item["IDCOMP"];
                    $quantidade = (int)$item["QUANTIDADE"];

                    // Devolve a quantidade ao estoque
                    $stmtEstoque = mysqli_prepare(
                        $conexao,
                        "UPDATE COMPONENTE SET QUANTIDADE = QUANTIDADE + ? WHERE IDCOMP = ?"
                    );
                    mysqli_stmt_bind_param($stmtEstoque, "ii", $quantidade, $idComp);

                    if (!mysqli_stmt_execute($stmtEstoque)) {
                        throw new Exception("Erro ao repor o estoque.");
                    }
                    mysqli_stmt_close($stmtEstoque);

                    // Registra a entrada no histórico do componente
                    $tipo = "ENTRADA";
                    $justificativa = "Devolução referente ao pedido #" . $idPedido;

                    $stmtHist = mysqli_prepare(
                        $conexao,
                        "INSERT INTO HISTORICO_COMPONENTE (IDCOMP, TIPO, QUANTIDADE, JUSTIFICATIVA)
                         VALUES (?, ?, ?, ?)"
                    );
                    mysqli_stmt_bind_param($stmtHist, "isis", $idComp, $tipo, $quantidade, $justificativa);

                    if (!mysqli_stmt_execute($stmtHist)) {
                        throw new Exception("Erro ao registrar o histórico do componente.");
                    }
                    mysqli_stmt_close($stmtHist);
                }
            }

            /*
             * Guarda a condição e as observações da devolução junto das
             * observações do pedido (mesmo padrão usado na análise).
             */
            $registro = "[DEVOLUÇÃO] Condição: " . $condicao;

            if ($observacao !== "") {
                $registro .= "\n" . $observacao;
            }

            $obsAntigas = trim((string)$pedidoAtual["OBSERVACOES"]);
            $novaObs = ($obsAntigas !== "")
                ? $pedidoAtual["OBSERVACOES"] . "\n\n" . $registro
                : $registro;

            $stmt = mysqli_prepare(
                $conexao,
                "UPDATE PEDIDO
                 SET STATUSPEDIDO = 'DEVOLVIDO',
                     DATA_DEVOLUCAO = CURDATE(),
                     OBSERVACOES = ?
                 WHERE IDPEDIDO = ?"
            );
            mysqli_stmt_bind_param($stmt, "si", $novaObs, $idPedido);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Erro ao atualizar o pedido.");
            }
            mysqli_stmt_close($stmt);

            $descricaoDevolucao = "Condição de devolução: " . $condicao;
            if ($observacao !== "") {
                $descricaoDevolucao .= "\nObservações: " . $observacao;
            }
            if (!$voltaAoEstoque) {
                $descricaoDevolucao .= "\nO estoque não foi reposto automaticamente devido à condição informada.";
            }

            registrarHistoricoPedido(
                $conexao,
                $idPedido,
                'Pedido devolvido',
                'Administrador',
                $descricaoDevolucao
            );

            mysqli_commit($conexao);

            header(
                "Location: painel_devolverpedidos.php?sucesso=" .
                ($voltaAoEstoque ? "devolvido" : "devolvido_sem_estoque")
            );
            exit;

        } catch (Exception $e) {

            mysqli_rollback($conexao);

            $mensagem = "Não foi possível registrar a devolução. " . $e->getMessage();
            $tipoMensagem = "erro";
        }
    }
}


/*
 * PEDIDOS RETIRADOS QUE AINDA NÃO FORAM DEVOLVIDOS
 */
$sql = "
SELECT
    p.IDPEDIDO,
    p.STATUSPEDIDO,
    p.DATA_PREVIADEV,

    u.NOME,
    u.EMAIL,
    u.TELEFONE,

    GROUP_CONCAT(c.NOME SEPARATOR ', ') AS COMPONENTES,
    GROUP_CONCAT(pc.QUANTIDADE SEPARATOR ', ') AS QUANTIDADES

FROM PEDIDO p

INNER JOIN USUARIO u
ON p.IDUSER = u.IDUSER

LEFT JOIN PEDIDO_COMP pc
ON p.IDPEDIDO = pc.IDPEDIDO

LEFT JOIN COMPONENTE c
ON pc.IDCOMP = c.IDCOMP

WHERE p.STATUSPEDIDO = 'RETIRADO'

GROUP BY p.IDPEDIDO

ORDER BY p.DATA_PREVIADEV ASC
";

$result = mysqli_query($conexao, $sql);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Devolver Pedidos | DRAH</title>

<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: #b7edea;
        color: #333;
        min-height: 100vh;
        padding-top: 140px;
    }

    /* HEADER */
    header {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 80px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0 32px;
        background: #006d77;
        z-index: 1000;
    }

    .logo {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .logo img {
        height: 50px;
        width: auto;
        display: block;
    }

    .menu-superior {
        display: flex;
        gap: 15px;
        align-items: center;
    }

    .menu-superior a {
        background: #00c2c7;
        color: white;
        border: none;
        padding: 10px 22px;
        border-radius: 20px;
        font-weight: 600;
        text-decoration: none !important;
    }

    .menu-superior a:hover {
        background: #006d77;
    }

    .menu-superior a.active {
        background: white;
        color: #006d77;
    }

    /* SUB NAV */
    .subnav {
        position: fixed;
        top: 80px;
        left: 0;
        width: 100%;
        display: flex;
        justify-content: center;
        gap: 18px;
        padding: 10px 0;
        background: #b7edea;
        z-index: 999;
    }

    .subnav a {
        background: #e5ffff;
        color: #006d77;
        text-decoration: none;
        padding: 10px 18px;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 700;
    }

    .subnav a:hover,
    .subnav a.active {
        background: #006d77;
        color: white;
    }

    /* CONTAINER E TÍTULO */
    .container {
        width: 100%;
        padding: 8px 18px;
        flex: 1;
    }

    h2 {
        text-align: center;
        color: #006d77;
        font-size: 24px;
        margin-bottom: 20px;
        font-weight: 800;
    }

    /* BARRA DE PESQUISA */
    .search-bar {
        display: flex;
        justify-content: center;
        margin-bottom: 22px;
    }

    .search-bar input {
        width: 90%;
        max-width: 500px;
        padding: 12px;
        border-radius: 12px;
        border: 2px solid #006d77;
        font-size: 15px;
        outline: none;
        background: white;
    }

    /* MENSAGENS */
    .msg {
        width: 92%;
        max-width: 860px;
        margin: 0 auto 18px auto;
        padding: 12px 16px;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 700;
        text-align: center;
    }

    .msg.sucesso { background: honeydew; border: 1px solid green; color: green; }
    .msg.erro    { background: mistyrose; border: 1px solid red; color: red; }
    .msg.aviso   { background: #fff3e6; border: 1px solid #b35a00; color: #8a4500; }
    .msg.info    { background: #ffffff; border: 2px solid #006d77; color: #006d77; }

    /* CARD PADRÃO (MESMO VISUAL DO AVALIAR PEDIDOS) */
    .pedido {
        width: 92%;
        max-width: 860px;
        background: white;
        border-radius: 12px;
        padding: 18px 20px;
        margin: 16px auto;
        box-shadow: 0 2px 8px rgba(0, 109, 119, 0.08);
        border: 2px solid transparent;
        transition: border-color 0.15s ease;
    }

    .pedido-linha {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 18px;
    }

    .info {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }

    .info .nome {
        font-size: 17px;
        font-weight: 700;
        color: #006d77;
    }

    .info .contato {
        font-size: 14px;
        color: #666;
        overflow-wrap: anywhere;
    }

    .extra {
        margin-left: auto;
        text-align: right;
        font-size: 14px;
        max-width: 55%;
    }

    .extra p {
        margin: 4px 0;
        color: #333;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    .label {
        font-weight: 700;
        color: #006d77;
    }

    .acoes-card {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-top: 14px;
    }

    .btn {
        background: #00c2c7;
        color: #003F47;
        font-size: 15px;
        font-weight: 700;
        padding: 8px 22px;
        border-radius: 19px;
        border: 2px solid #00c2c7;
        cursor: pointer;
    }

    .btn:hover {
        background: #006d77;
        color: #e5ffff;
        border: 2px solid #006d77;
    }

    /* TOPO DE STATUS DENTRO DO CARD */
    .card-topo {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 12px;
        padding-bottom: 10px;
        border-bottom: 1px solid #e5f5f4;
    }

    .status-badge {
        display: inline-block;
        font-size: 13px;
        font-weight: 700;
        padding: 5px 12px;
        border-radius: 8px;
    }

    /* ESTADO VAZIO */
    .sem-pedidos {
        background: white;
        width: 92%;
        max-width: 700px;
        margin: 40px auto;
        padding: 40px 30px;
        border-radius: 20px;
        text-align: center;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .sem-pedidos h3 {
        color: #006d77;
        font-size: 28px;
        margin-bottom: 10px;
    }

    .sem-pedidos p {
        color: #666;
        font-size: 17px;
        margin-bottom: 10px;
    }

    /*RODAPÉ*/
    footer {
        width: 100%;
        min-height: 55px;
        background: #006d77;
        color: white;
        display: flex;
        justify-content: center;
        align-items: center;
        text-align: center;
        padding: 15px 20px;
        font-size: 14px;
        font-weight: 500;
        flex-shrink: 0;
    }
    footer p {
        margin: 0;
    }

    @media (max-width: 680px) {
        header {
            padding: 0 16px;
        }
        .pedido-linha {
            flex-direction: column;
        }
        .extra {
            margin-left: 0;
            text-align: left;
            max-width: 100%;
            width: 100%;
            border-top: 1px solid #e5f5f4;
            padding-top: 10px;
        }
    }

    .pedido-clicavel {
        cursor: pointer;
    }

    .pedido-clicavel:hover {
        border-color: #00c2c7;
    }

    .dentro {
        background: #daf4e8;
        color: #14593d;
        border: 1.5px solid #2a9d6f;
    }

    .atrasado {
        background: #fde2df;
        color: #7d1b12;
        border: 1.5px solid #c93b2b;
    }

    .form-box {
        width: 92%;
        max-width: 860px;
        background: #e5fffa;
        border: 2px solid #00c2c7;
        border-radius: 12px;
        padding: 20px;
        margin: -6px auto 20px auto;
        display: none;
    }

    .form-box select,
    .form-box textarea {
        width: 100%;
        padding: 10px 12px;
        border-radius: 10px;
        border: 2px solid #006d77;
        margin-top: 6px;
        font-size: 15px;
        font-family: inherit;
        background: white;
    }

    .form-box textarea {
        min-height: 90px;
        resize: vertical;
    }

    .nota-estoque {
        font-size: 13px;
        color: #555;
        margin: 8px 0 12px 0;
        line-height: 1.45;
    }

    .btn-confirmar {
        margin-top: 14px;
        background: #006d77;
        color: white;
        font-size: 15px;
        font-weight: 700;
        padding: 10px 22px;
        border: 2px solid #006d77;
        border-radius: 19px;
        cursor: pointer;
        width: 100%;
    }

    .btn-confirmar:hover {
        background: #003F47;
        border-color: #003F47;
    }
</style>
</head>
<body>
<!-- HEADER -->
<header>
    <div class="logo">
        <a href="catalogo_adm.php"><img src="imagens/logo_branco.png" alt="Devolução e Reserva de Aparelhos de Hardware"></a>
    </div>
    <nav class="menu-superior">
        <a href="catalogo_adm.php">Início</a>
        <a href="painel_pedidos.php">Pedidos</a>
        <a href="painel_avaliarpedidos.php">Avaliação</a>
        <a href="painel_historicopedidos.php">Histórico</a>
        <a href="painel_devolverpedidos.php" class="active">Devolução</a>
        <a href="paineladm.php">Painel ADM</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<!-- SUB NAV -->
<div class="subnav">
    <a href="painel_avaliarpedidos.php">Avaliar Pedidos</a>
    <a href="painel_historicopedidos.php">Histórico de Pedidos</a>
    <a href="painel_devolverpedidos.php" class="active">Devolver Pedidos</a>
</div>

<div class="container">
    <h2>Devolver Pedidos</h2>

    <?php if ($mensagem !== ""): ?>
        <div class="msg <?= h($tipoMensagem) ?>"><?= h($mensagem) ?></div>
    <?php endif; ?>

    <div class="search-bar">
        <input
            type="text"
            id="pesquisa"
            placeholder="Pesquisar pedidos..."
            onkeyup="filtrarPedidos()"
        />
    </div>

    <?php if (mysqli_num_rows($result) > 0): ?>

        <?php
        while ($pedido = mysqli_fetch_assoc($result)):
            $dataPrevista = strtotime($pedido['DATA_PREVIADEV']);
            $hoje = strtotime(date('Y-m-d'));
            $atrasado = ($dataPrevista && $dataPrevista < $hoje);
        ?>

        <div
            class="pedido pedido-clicavel pedido-item"
            id="pedido<?= (int)$pedido['IDPEDIDO'] ?>"
            onclick="mostrarForm('<?= (int)$pedido['IDPEDIDO'] ?>')"
        >
            <div class="card-topo">
                <span class="status-badge <?= $atrasado ? 'atrasado' : 'dentro' ?>">
                    <?= $atrasado ? 'Atrasado' : 'Dentro do prazo' ?>
                </span>
            </div>

            <div class="pedido-linha">
                <div class="info">
                    <span class="nome"><?= h($pedido['NOME']) ?></span>
                    <span class="contato">📧 <?= h($pedido['EMAIL']) ?></span>
                    <span class="contato">📱 <?= h($pedido['TELEFONE']) ?></span>

                    <div class="acoes-card">
                        <button
                            type="button"
                            class="btn"
                            onclick="event.stopPropagation(); mostrarForm('<?= (int)$pedido['IDPEDIDO'] ?>')">
                            Registrar devolução
                        </button>
                    </div>
                </div>

                <div class="extra">
                    <p>
                        <span class="label">Pedido:</span>
                        #<?= (int)$pedido['IDPEDIDO'] ?>
                    </p>
                    <p>
                        <span class="label">Componentes:</span>
                        <?= h($pedido['COMPONENTES'] ?: '—') ?>
                    </p>
                    <p>
                        <span class="label">Quantidades:</span>
                        <?= h($pedido['QUANTIDADES'] ?: '—') ?>
                    </p>
                    <p>
                        <span class="label">Devolução prevista:</span>
                        <?= dataBR($pedido['DATA_PREVIADEV']) ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="form-box" id="form<?= (int)$pedido['IDPEDIDO'] ?>"></div>

        <?php endwhile; ?>

    <?php else: ?>
        <div class="sem-pedidos">
            <h3>Nenhuma devolução pendente</h3>
            <p>Todos os pedidos já foram devolvidos.</p>
        </div>
    <?php endif; ?>
</div>

<script>
function mostrarForm(id) {
    const formBox = document.getElementById("form" + id);
    const jaAberto = formBox.style.display === "block";

    document.querySelectorAll('.form-box').forEach(form => {
        form.style.display = 'none';
    });

    if (jaAberto) {
        return;
    }

    formBox.innerHTML = `
        <form
            method="POST"
            action="painel_devolverpedidos.php"
            onsubmit="return confirm('Confirmar a devolução do pedido #${id}?');"
        >
            <input type="hidden" name="idpedido" value="${id}">

            <p style="
                text-align: center;
                font-size: 18px;
                font-weight: 800;
                color: #006d77;
                margin-bottom: 14px;
            ">
                Registrar devolução do pedido #${id}
            </p>

            <label class="label" for="cond${id}">
                Condição de devolução:
            </label>

            <select id="cond${id}" name="condicao">
                <option value="Perfeito estado">Perfeito estado</option>
                <option value="Pequenos danos">Pequenos danos</option>
                <option value="Danos graves">Danos graves</option>
                <option value="Faltando itens">Faltando itens</option>
            </select>

            <p class="nota-estoque">
                Perfeito estado e pequenos danos: os itens voltam ao estoque.
                Danos graves ou itens faltando: o estoque não é reposto
                automaticamente.
            </p>

            <label class="label" for="obs${id}">
                Observações:
            </label>

            <textarea
                id="obs${id}"
                name="observacao"
                placeholder="Ex: veio sem caixa..."
            ></textarea>

            <button type="submit" class="btn-confirmar">
                Confirmar devolução
            </button>
        </form>
    `;

    formBox.style.display = "block";
    formBox.scrollIntoView({
        behavior: 'smooth',
        block: 'center'
    });
}

function semAcento(t) {
    return t.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
}

// true se TODAS as palavras digitadas aparecem no texto
function combina(texto, digitado) {
    const termos = semAcento(digitado.trim()).split(/\s+/).filter(Boolean);
    const alvo = semAcento(texto);
    return termos.every(t => alvo.includes(t));
}

function filtrarPedidos() {
    const digitado = document.getElementById("pesquisa").value;
    document.querySelectorAll(".pedido-item").forEach(pedido => {
        const nome = pedido.querySelector(".nome");
        const status = pedido.querySelector(".status-badge");
        const texto = (nome ? nome.textContent : "") + " " + (status ? status.textContent : "");
        const formBox = pedido.nextElementSibling;

        if (combina(texto, digitado)) {
            pedido.style.display = "block";
        } else {
            pedido.style.display = "none";
            if (formBox && formBox.classList.contains("form-box")) {
                formBox.style.display = "none";
            }
        }
    });
}
</script>

<footer>
    <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
</footer>
</body>
</html>