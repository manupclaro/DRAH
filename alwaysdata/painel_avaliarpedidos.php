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
 * MENSAGENS (vindas da tela de análise)
 */
$mensagem = "";
$tipoMensagem = "";

switch ($_GET["sucesso"] ?? "") {

    case "recusado":
        $mensagem = "Pedido recusado. Ele foi para o Histórico de Pedidos.";
        $tipoMensagem = "sucesso";
        break;

    case "alteracao":
        $mensagem = "Solicitação enviada! O pedido ficará aguardando a resposta do usuário em “Meus Pedidos”.";
        $tipoMensagem = "sucesso";
        break;
}


/*
 * PEDIDOS QUE AINDA PRECISAM SER ANALISADOS
 * (LEFT JOIN: o pedido aparece mesmo que não tenha itens gravados)
 */
$sql = "
SELECT
    p.IDPEDIDO,
    p.STATUSPEDIDO,
    p.DATA_RETIRADA,

    u.NOME,
    u.EMAIL,
    u.TELEFONE,

    GROUP_CONCAT(c.NOME SEPARATOR ', ') AS COMPONENTES

FROM PEDIDO p

INNER JOIN USUARIO u
ON p.IDUSER = u.IDUSER

LEFT JOIN PEDIDO_COMP pc
ON p.IDPEDIDO = pc.IDPEDIDO

LEFT JOIN COMPONENTE c
ON pc.IDCOMP = c.IDCOMP

WHERE p.STATUSPEDIDO IN ('Pendente', 'Pedido em Análise')

GROUP BY p.IDPEDIDO

ORDER BY p.DATA_PEDIDO ASC
";

$result = mysqli_query($conexao, $sql);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Avaliar Pedidos | DRAH</title>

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
        <a href="painel_avaliarpedidos.php" class="active">Avaliação</a>
        <a href="painel_historicopedidos.php">Histórico</a>
        <a href="painel_devolverpedidos.php">Devolução</a>
        <a href="paineladm.php">Painel ADM</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<!-- SUB NAV -->
<div class="subnav">
    <a href="painel_avaliarpedidos.php" class="active">Avaliar Pedidos</a>
    <a href="painel_historicopedidos.php">Histórico de Pedidos</a>
    <a href="painel_devolverpedidos.php">Devolver Pedidos</a>
</div>

<!-- LISTAGEM -->
<div class="container">
    <h2>Pedidos Pendentes para Análise</h2>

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

        <?php while ($pedido = mysqli_fetch_assoc($result)): ?>
            <div class="pedido pedido-item">
                <div class="pedido-linha">
                    <div class="info">
                        <span class="nome"><?= h($pedido['NOME']) ?></span>
                        <span class="contato">📧 <?= h($pedido['EMAIL']) ?></span>
                        <span class="contato">📱 <?= h($pedido['TELEFONE']) ?></span>

                        <div class="acoes-card">
                            <button
                                type="button"
                                class="btn"
                                onclick="location.href='painel_analisepedido.php?id=<?= (int)$pedido['IDPEDIDO'] ?>'">
                                Analisar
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
                            <span class="label">Retirada:</span>
                            <?= $pedido['DATA_RETIRADA'] ? dataBR($pedido['DATA_RETIRADA']) : "Não definida" ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>

    <?php else: ?>
        <div class="sem-pedidos">
            <h3>Nenhum pedido pendente</h3>
            <p>Todos os pedidos já foram analisados no momento.</p>
        </div>
    <?php endif; ?>
</div>

<script>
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
        const texto = nome ? nome.textContent : "";
        pedido.style.display = combina(texto, digitado) ? "block" : "none";
    });
}
</script>

<footer>
    <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
</footer>
</body>
</html>