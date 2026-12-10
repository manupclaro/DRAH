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
    header("Location: index_padrao.php");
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

  .pedido-card {
    width: 90%;
    max-width: 750px;
    background: white;
    border-left: 6px solid #006d77;
    border-radius: 14px;
    padding: 18px;
    margin: 18px auto;
    cursor: pointer;
    position: relative;
  }
  .pedido-card:hover {
    border: 2px solid #00c2c7;
    border-left: 6px solid #006d77;
  }

  .status-prazo {
    font-size: 14px;
    font-weight: 700;
    padding: 6px 10px;
    border-radius: 8px;
    text-align: center;
    margin-bottom: 10px;
  }

  .dentro {background: #b7f5c2; color: green;}
  .atrasado {background: #ffbaba; color: red;}

  .label {font-weight:700; color: #006d77;}
  p {font-size:15px; color:#333; margin:5px 0;}

  .form-box {
    width: 90%;
    max-width: 750px;
    background: #E5FFFA;
    border-left: 6px solid #006d77;
    border-radius: 14px;
    padding: 20px;
    margin: 12px auto 26px auto;
    display: none;
  }

  select, textarea {
    width:100%;
    padding:10px;
    border-radius:10px;
    border:2px solid #006d77;
    margin-top:6px;
    font-size:15px;
  }

  .btn-confirmar {
    margin-top:14px;
    background:#006d77;
    color:white;
    font-size:16px;
    font-weight:700;
    padding:10px 20px;
    border:none;
    border-radius:10px;
    cursor:pointer;
    width:100%;
  }
  .btn-confirmar:hover {background:#003F47;}

  /* RODAPÉ */
    footer {
        bottom: 15px;
        font-size: 12px;
        color: #666;
        text-align: center;
        margin-top: 25px;
        margin-bottom: 25px;
    }

    .sem-pedidos{
    background:white;
    width:100%;
    max-width:700px;
    margin:40px auto;
    padding:40px 30px;
    border-radius:20px;
    text-align:center;
}

.sem-pedidos h3{
    color:#006d77;
    font-size:30px;
    margin-bottom:10px;
}

.sem-pedidos p{
    color:#666;
    font-size:17px;
    margin-bottom:25px;
}

.sem-pedidos img{
    width:100%;
    max-width:320px;
    height:auto;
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

    /* MENSAGENS */
    .msg {
        width: 90%;
        max-width: 750px;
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

    .nota-estoque {
        font-size: 13px;
        color: #666;
        margin: 8px 0 4px 0;
    }
</style>
</head>
<body>
<!-- HEADER -->
    <header>
        <div class="logo">
        <a href="index_adm.php"><img src="imagens/logo_branco.png" alt="Devolução e Reserva de Aparelhos de Hardware"></a>
        </div>
        <nav class="menu-superior">
            <a href="index_adm.php">Início</a>
            <a href="painel_pedidos.php" class="active">Pedidos</a>
            <a href="paineladm.html">Painel ADM</a>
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
 <h2>↩ Devolver Pedidos</h2>

<?php if ($mensagem !== ""): ?>
    <div class="msg <?= h($tipoMensagem) ?>"><?= h($mensagem) ?></div>
<?php endif; ?>

<div class="search-bar" style="display:flex; justify-content:center; margin-bottom:22px;">
    <input
        type="text"
        id="pesquisa"
        placeholder="🔍 Pesquisar pedidos..."

        style="
            width:90%;
            max-width:500px;
            padding:12px;
            border-radius:12px;
            border:2px solid #006d77;
            font-size:15px;
            outline:none;
        "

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
    class="pedido-card pedido-item"
    id="pedido<?= (int)$pedido['IDPEDIDO'] ?>"
    onclick="mostrarForm('<?= (int)$pedido['IDPEDIDO'] ?>')"
>

    <div class="status-prazo <?= $atrasado ? 'atrasado' : 'dentro' ?>">
        <?= $atrasado ? '🔴 Atrasado' : '🟢 Dentro do prazo' ?>
    </div>

    <p>
        <span class="label">Pedido:</span>
        #<?= (int)$pedido['IDPEDIDO'] ?>
    </p>

    <p>
        <span class="label">Usuário:</span>
        <?= h($pedido['NOME']) ?>
    </p>

    <p>
        <span class="label">Email:</span>
        <?= h($pedido['EMAIL']) ?>
    </p>

    <p>
        <span class="label">Telefone:</span>
        <?= h($pedido['TELEFONE']) ?>
    </p>

    <p>
        <span class="label">Devolução prevista:</span>
        <?= dataBR($pedido['DATA_PREVIADEV']) ?>
    </p>

    <p>
        <span class="label">Componentes:</span>
        <?= h($pedido['COMPONENTES'] ?: '—') ?>
    </p>

    <p>
        <span class="label">Quantidades:</span>
        <?= h($pedido['QUANTIDADES'] ?: '—') ?>
    </p>

</div>

<div
    class="form-box"
    id="form<?= (int)$pedido['IDPEDIDO'] ?>"
></div>

<?php endwhile; ?>

<?php else: ?>

<div class="sem-pedidos">

    <h3>🎉 Nenhuma devolução pendente</h3>

    <p>
        Todos os pedidos já foram devolvidos.
    </p>

    <img src="imagens/sem_pedidos.png" alt="Nenhuma devolução pendente">

</div>

<?php endif; ?>
<footer>Copyright © 2026 - 2MB | DRAH - Devolução e Reserva de Aparelhos de Hardware</footer>
</div>

<script>

function mostrarForm(id){

    document
    .querySelectorAll('.form-box')
    .forEach(form => form.style.display = 'none');

    let formBox = document.getElementById("form" + id);

    formBox.innerHTML = `

        <form
            method="POST"
            action="painel_devolverpedidos.php"
            onsubmit="return confirm('Confirmar a devolução do pedido #${id}?');"
        >

            <input type="hidden" name="idpedido" value="${id}">

            <p style="
                text-align:center;
                font-size:18px;
                font-weight:800;
                color:#006d77;
                margin-bottom:14px;
            ">
                Registrar devolução do pedido #${id}
            </p>

            <label class="label" for="cond${id}">
                Condição de devolução:
            </label>

            <select id="cond${id}" name="condicao">
                <option value="Perfeito estado">Perfeito estado ✅</option>
                <option value="Pequenos danos">Pequenos danos ⚠</option>
                <option value="Danos graves">Danos graves ❗</option>
                <option value="Faltando itens">Faltando itens ⛔</option>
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
                ✅ Confirmar devolução
            </button>

        </form>

    `;

    formBox.style.display = "block";

    formBox.scrollIntoView({
        behavior:'smooth',
        block:'center'
    });
}

function filtrarPedidos(){

    let input = document
    .getElementById("pesquisa")
    .value
    .toLowerCase();

    let pedidos = document
    .querySelectorAll(".pedido-item");

    pedidos.forEach(pedido => {

        let texto = pedido.innerText.toLowerCase();
        let formBox = pedido.nextElementSibling;

        if(texto.includes(input)){
            pedido.style.display = "block";
        }else{
            pedido.style.display = "none";

            if(formBox){
                formBox.style.display = "none";
            }
        }

    });
}
</script>
</body>
</html>
