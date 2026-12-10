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

$mensagemPainel = $_SESSION['msg_painel_pedidos'] ?? '';
unset($_SESSION['msg_painel_pedidos']);

/*
 * CANCELAR PEDIDO APROVADO
 * O status "Pedido Aprovado" aparece no painel como "A preparar para retirada".
 */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["acao"] ?? '') === "cancelar") {
    $idPedido = (int)($_POST["idpedido"] ?? 0);
    $motivo = trim($_POST["motivo"] ?? '');
    $transacaoIniciada = false;

    try {
        if ($idPedido <= 0) {
            throw new Exception("Pedido inválido para cancelamento.");
        }
        if ($motivo === '') {
            throw new Exception("Informe o motivo do cancelamento.");
        }

        mysqli_begin_transaction($conexao);
        $transacaoIniciada = true;

        // Bloqueia o pedido durante a operação para impedir cancelamento ou baixa duplicada.
        $stmtPedido = mysqli_prepare($conexao,
            "SELECT STATUSPEDIDO, OBSERVACOES FROM PEDIDO WHERE IDPEDIDO = ? FOR UPDATE");
        if (!$stmtPedido) {
            throw new Exception("Não foi possível consultar o pedido.");
        }
        mysqli_stmt_bind_param($stmtPedido, "i", $idPedido);
        if (!mysqli_stmt_execute($stmtPedido)) {
            throw new Exception("Não foi possível consultar o pedido.");
        }
        $resultadoPedido = mysqli_stmt_get_result($stmtPedido);
        $pedidoAtual = mysqli_fetch_assoc($resultadoPedido);
        mysqli_stmt_close($stmtPedido);

        $statusAtual = mb_strtolower(trim((string)($pedidoAtual['STATUSPEDIDO'] ?? '')), 'UTF-8');
        if (!$pedidoAtual || $statusAtual !== 'pedido aprovado') {
            throw new Exception("Este pedido não está mais na etapa de preparação para retirada.");
        }

        // Guarda a situação anterior antes de registrar o cancelamento.
        garantirHistoricoInicialPedido($conexao, $idPedido);

        // O motivo fica em OBSERVACOES, que já existe na tabela PEDIDO.
        $observacoesAntigas = trim((string)($pedidoAtual['OBSERVACOES'] ?? ''));
        $motivoHistorico = mb_substr('Cancelado pelo administrador: ' . $motivo, 0, 255);
        $registroCancelamento = '[CANCELAMENTO PELO ADMINISTRADOR - ' . date('d/m/Y H:i') . "]\n" . $motivoHistorico;
        $observacoesAtualizadas = ($observacoesAntigas !== '')
            ? $observacoesAntigas . "\n\n" . $registroCancelamento
            : $registroCancelamento;

        $stmtAtualizar = mysqli_prepare($conexao,
            "UPDATE PEDIDO
             SET STATUSPEDIDO = 'CANCELADO', OBSERVACOES = ?
             WHERE IDPEDIDO = ? AND STATUSPEDIDO = 'Pedido Aprovado'");
        if (!$stmtAtualizar) {
            throw new Exception("Não foi possível preparar o cancelamento do pedido.");
        }
        mysqli_stmt_bind_param($stmtAtualizar, "si", $observacoesAtualizadas, $idPedido);
        if (!mysqli_stmt_execute($stmtAtualizar) || mysqli_stmt_affected_rows($stmtAtualizar) !== 1) {
            mysqli_stmt_close($stmtAtualizar);
            throw new Exception("O pedido já foi alterado e não pôde ser cancelado.");
        }
        mysqli_stmt_close($stmtAtualizar);

        // O pedido aprovado já teve o estoque baixado: devolve as quantidades.
        $stmtEstoque = mysqli_prepare($conexao,
            "UPDATE COMPONENTE c
             INNER JOIN PEDIDO_COMP pc ON pc.IDCOMP = c.IDCOMP
             SET c.QUANTIDADE = c.QUANTIDADE + pc.QUANTIDADE
             WHERE pc.IDPEDIDO = ?");
        if (!$stmtEstoque) {
            throw new Exception("Não foi possível preparar a devolução dos itens ao estoque.");
        }
        mysqli_stmt_bind_param($stmtEstoque, "i", $idPedido);
        if (!mysqli_stmt_execute($stmtEstoque)) {
            throw new Exception("Não foi possível devolver os itens ao estoque.");
        }
        mysqli_stmt_close($stmtEstoque);

        // Registra a entrada no histórico de componentes.
        $stmtHistoricoEstoque = mysqli_prepare($conexao,
            "INSERT INTO HISTORICO_COMPONENTE (IDCOMP, TIPO, QUANTIDADE, JUSTIFICATIVA)
             SELECT pc.IDCOMP, 'ENTRADA', pc.QUANTIDADE,
                    CONCAT('Entrada referente ao cancelamento do pedido #', pc.IDPEDIDO)
             FROM PEDIDO_COMP pc
             WHERE pc.IDPEDIDO = ?");
        if (!$stmtHistoricoEstoque) {
            throw new Exception("Não foi possível preparar o registro de entrada no estoque.");
        }
        mysqli_stmt_bind_param($stmtHistoricoEstoque, "i", $idPedido);
        if (!mysqli_stmt_execute($stmtHistoricoEstoque)) {
            throw new Exception("Não foi possível registrar a entrada no histórico de componentes.");
        }
        mysqli_stmt_close($stmtHistoricoEstoque);

        // Salva o evento com o estado CANCELADO na linha do tempo de pedidos.
        registrarHistoricoPedido(
            $conexao,
            $idPedido,
            'Pedido cancelado',
            'Administrador',
            $motivoHistorico
        );

        mysqli_commit($conexao);
        $transacaoIniciada = false;
        $_SESSION['msg_painel_pedidos'] = 'Pedido cancelado com sucesso. O cancelamento foi registrado no histórico.';

    } catch (Throwable $e) {
        if ($transacaoIniciada) {
            mysqli_rollback($conexao);
        }
        error_log('Erro ao cancelar pedido #' . $idPedido . ' no painel administrativo: ' . $e->getMessage());
        $_SESSION['msg_painel_pedidos'] = 'Não foi possível cancelar o pedido: ' . $e->getMessage();
    }

    header("Location: painel_pedidos.php");
    exit;
}

/*
 * ALTERAÇÃO DE STATUS
 */
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $idPedido = intval($_POST["idpedido"]);
    $acao = $_POST["acao"];

    // Busca o status atual do pedido
    $sqlStatus = "SELECT STATUSPEDIDO FROM PEDIDO WHERE IDPEDIDO = ?";
    $stmtStatus = mysqli_prepare($conexao, $sqlStatus);
    mysqli_stmt_bind_param($stmtStatus, "i", $idPedido);
    mysqli_stmt_execute($stmtStatus);

    $resultadoStatus = mysqli_stmt_get_result($stmtStatus);
    $pedidoAtual = mysqli_fetch_assoc($resultadoStatus);

    if ($pedidoAtual) {

        $statusAtual = $pedidoAtual["STATUSPEDIDO"];

        /*
         * PEDIDO APROVADO -> RETIRADO
         */
        if ($acao == "retirar" && $statusAtual == "Pedido Aprovado") {

            $sqlUpdate = "
                UPDATE PEDIDO
                SET STATUSPEDIDO = 'RETIRADO'
                WHERE IDPEDIDO = ?
            ";

            $stmt = mysqli_prepare($conexao, $sqlUpdate);
            mysqli_stmt_bind_param($stmt, "i", $idPedido);
            mysqli_stmt_execute($stmt);
        }

        /*
         * RETIRADO -> DEVOLVIDO
         */
        elseif ($acao == "devolver" && $statusAtual == "RETIRADO") {

            $sqlUpdate = "
                UPDATE PEDIDO
                SET 
                    STATUSPEDIDO = 'DEVOLVIDO',
                    DATA_DEVOLUCAO = CURDATE()
                WHERE IDPEDIDO = ?
            ";

            $stmt = mysqli_prepare($conexao, $sqlUpdate);
            mysqli_stmt_bind_param($stmt, "i", $idPedido);
            mysqli_stmt_execute($stmt);
        }

    }

    // Volta para a própria página depois da alteração
    header("Location: painel_pedidos.php");
    exit;
}


/*
 * BUSCA DOS PEDIDOS
 *
 * A ordenação considera:
 * - Pedido Aprovado: data de retirada
 * - Retirado: data prevista de devolução
 */
$sql = "
SELECT 
    p.IDPEDIDO,
    p.STATUSPEDIDO,
    p.JUSTIFICATIVA,
    p.OBSERVACOES,
    p.DATA_PEDIDO,
    p.DATA_RETIRADA,
    p.DATA_PREVIADEV,
    p.DATA_DEVOLUCAO,

    u.NOME,
    u.EMAIL,
    u.TELEFONE,

    GROUP_CONCAT(c.NOME SEPARATOR ', ') AS COMPONENTES,
    GROUP_CONCAT(pc.QUANTIDADE SEPARATOR ', ') AS QUANTIDADES

FROM PEDIDO p

INNER JOIN USUARIO u 
ON p.IDUSER = u.IDUSER

INNER JOIN PEDIDO_COMP pc 
ON p.IDPEDIDO = pc.IDPEDIDO

INNER JOIN COMPONENTE c 
ON pc.IDCOMP = c.IDCOMP

WHERE 
    p.STATUSPEDIDO IN ('Pedido Aprovado', 'RETIRADO')

GROUP BY p.IDPEDIDO

ORDER BY
    CASE
        WHEN p.STATUSPEDIDO = 'Pedido Aprovado' THEN p.DATA_RETIRADA
        WHEN p.STATUSPEDIDO = 'RETIRADO' THEN p.DATA_PREVIADEV
    END ASC
";

$result = mysqli_query($conexao, $sql);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Painel de Pedidos | DRAH</title>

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

    /* CORES PADRONIZADAS DE STATUS (PALETA DRAH) */
    .status-analise {
        background: #e3e7fb;
        color: #23307a;
        border: 1.5px solid #3f51b5;
    }

    .status-alteracao {
        background: #fff3cd;
        color: #7a4d00;
        border: 1.5px solid #d48806;
    }

    .status-aprovado {
        background: #daf4e8;
        color: #14593d;
        border: 1.5px solid #2a9d6f;
    }

    .status-recusado {
        background: #fde2df;
        color: #7d1b12;
        border: 1.5px solid #c93b2b;
    }

    .status-retirado {
        background: #ffe5d9;
        color: #8f2d0b;
        border: 1.5px solid #ED5721;
    }

    .status-devolvido {
        background: #d6f3f2;
        color: #00464d;
        border: 1.5px solid #006d77;
    }

    .status-cancelado {
        background: #e4eaed;
        color: #344750;
        border: 1.5px solid #607d8b;
    }

    /* DETALHES EXTRAS DO PEDIDO EM ANDAMENTO */
    .pedido-detalhes-extras {
        margin-top: 14px;
        padding-top: 12px;
        border-top: 1px solid #e5f5f4;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px 18px;
        font-size: 14px;
    }

    .pedido-detalhes-extras p {
        margin: 0;
        color: #333;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    @media (max-width: 680px) {
        .pedido-detalhes-extras {
            grid-template-columns: 1fr;
        }
    }

    /* CANCELAR PEDIDO */
    .btn-cancelar-pedido {
        background: #fff;
        color: #b3261e;
        font-size: 15px;
        font-weight: 700;
        padding: 8px 20px;
        border-radius: 19px;
        border: 2px solid #b3261e;
        cursor: pointer;
    }

    .btn-cancelar-pedido:hover {
        background: #b3261e;
        color: white;
    }

    .modal-cancelar {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 3000;
        background: rgba(0, 0, 0, 0.6);
        justify-content: center;
        align-items: center;
    }

    .modal-cancelar .modal-box {
        background: white;
        padding: 30px;
        border-radius: 15px;
        width: 90%;
        max-width: 450px;
    }

    .modal-cancelar h3 {
        color: #b3261e;
        margin-bottom: 12px;
    }

    .modal-cancelar textarea {
        width: 100%;
        min-height: 100px;
        padding: 12px;
        border: 2px solid #b7edea;
        border-radius: 10px;
        resize: vertical;
        font-family: inherit;
        margin: 10px 0;
    }

    .modal-cancelar .botoes {
        display: flex;
        gap: 10px;
    }

    .modal-cancelar .botoes button {
        flex: 1;
        margin-top: 0;
    }

    .btn-voltar-modal {
        background: #fff;
        color: #333;
        font-size: 15px;
        font-weight: 700;
        padding: 8px 18px;
        border-radius: 19px;
        border: 2px solid #999;
        cursor: pointer;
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
        <a href="painel_pedidos.php" class="active">Pedidos</a>
        <a href="paineladm.php">Painel ADM</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<!-- SUB NAV -->
<div class="subnav">
    <a href="painel_avaliarpedidos.php">Avaliar Pedidos</a>
    <a href="painel_historicopedidos.php">Histórico de Pedidos</a>
    <a href="painel_devolverpedidos.php">Devolver Pedidos</a>
</div>

<!-- CONTEÚDO -->
<div class="container">
    <h2>Pedidos em andamento</h2>

    <?php if ($mensagemPainel !== ''): ?>
        <div class="msg info">
            <?= htmlspecialchars($mensagemPainel, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="search-bar">
        <input
            type="text"
            id="pesquisa"
            placeholder="Pesquisar pedidos..."
            onkeyup="filtrarPedidos()"
        />
    </div>

    <?php if ($result && mysqli_num_rows($result) > 0): ?>
        <?php
        while ($pedido = mysqli_fetch_assoc($result)) {
            $statusNormalizado = mb_strtolower(trim((string)$pedido['STATUSPEDIDO']), 'UTF-8');
            if ($statusNormalizado === 'retirado' || $statusNormalizado === 'pedido retirado') {
                $statusClass = "status-retirado";
                $statusTexto = "Pedido Retirado — Aguardando devolução";
            } elseif ($statusNormalizado === 'devolvido' || $statusNormalizado === 'pedido devolvido') {
                $statusClass = "status-devolvido";
                $statusTexto = "Pedido Devolvido";
            } elseif ($statusNormalizado === 'recusado' || $statusNormalizado === 'pedido recusado') {
                $statusClass = "status-recusado";
                $statusTexto = "Pedido Recusado";
            } elseif ($statusNormalizado === 'cancelado' || $statusNormalizado === 'pedido cancelado') {
                $statusClass = "status-cancelado";
                $statusTexto = "Pedido Cancelado";
            } elseif ($statusNormalizado === 'pedido em alteração') {
                $statusClass = "status-alteracao";
                $statusTexto = "Pedido em Alteração";
            } elseif ($statusNormalizado === 'pedido aprovado' || $statusNormalizado === 'aprovado') {
                $statusClass = "status-aprovado";
                $statusTexto = "Pedido Aprovado — A preparar para retirada";
            } else {
                $statusClass = "status-analise";
                $statusTexto = "Pedido em Análise";
            }
        ?>
        <div class="pedido pedido-item">
            <div class="card-topo">
                <span class="status-badge <?php echo $statusClass; ?>">
                    <?php echo $statusTexto; ?>
                </span>
            </div>

            <div class="pedido-linha">
                <div class="info">
                    <span class="nome"><?php echo htmlspecialchars((string)$pedido['NOME'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="contato">📧 <?php echo htmlspecialchars((string)$pedido['EMAIL'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="contato">📱 <?php echo htmlspecialchars((string)$pedido['TELEFONE'], ENT_QUOTES, 'UTF-8'); ?></span>

                    <div class="acoes-card">
                        <?php if ($pedido['STATUSPEDIDO'] == 'Pedido Aprovado') { ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="idpedido" value="<?php echo (int)$pedido['IDPEDIDO']; ?>">
                                <input type="hidden" name="acao" value="retirar">
                                <button type="submit" class="btn">Marcar como retirado</button>
                            </form>

                            <button type="button" class="btn-cancelar-pedido"
                                    onclick="abrirCancelar(<?php echo (int)$pedido['IDPEDIDO']; ?>)">
                                Cancelar pedido
                            </button>
                        <?php } ?>

                        <?php if ($pedido['STATUSPEDIDO'] == 'RETIRADO') { ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="idpedido" value="<?php echo (int)$pedido['IDPEDIDO']; ?>">
                                <input type="hidden" name="acao" value="devolver">
                                <button type="submit" class="btn">Marcar como devolvido</button>
                            </form>
                        <?php } ?>
                    </div>
                </div>

                <div class="extra">
                    <p>
                        <span class="label">Pedido:</span>
                        #<?php echo (int)$pedido['IDPEDIDO']; ?>
                    </p>
                    <p>
                        <span class="label">Componentes:</span>
                        <?php echo htmlspecialchars((string)($pedido['COMPONENTES'] ?: '—'), ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <p>
                        <span class="label">Quantidade:</span>
                        <?php echo htmlspecialchars((string)($pedido['QUANTIDADES'] ?: '—'), ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <p>
                        <span class="label">Retirada:</span>
                        <?php echo date('d/m/Y', strtotime($pedido['DATA_RETIRADA'])); ?>
                    </p>
                    <p>
                        <span class="label">Devolução prevista:</span>
                        <?php echo date('d/m/Y', strtotime($pedido['DATA_PREVIADEV'])); ?>
                    </p>
                </div>
            </div>

            <div class="pedido-detalhes-extras">
                <p>
                    <span class="label">Justificativa:</span>
                    <?php echo trim((string)$pedido['JUSTIFICATIVA']) !== '' ? nl2br(htmlspecialchars((string)$pedido['JUSTIFICATIVA'], ENT_QUOTES, 'UTF-8')) : '—'; ?>
                </p>
                <p>
                    <span class="label">Observações:</span>
                    <?php echo trim((string)$pedido['OBSERVACOES']) !== '' ? nl2br(htmlspecialchars((string)$pedido['OBSERVACOES'], ENT_QUOTES, 'UTF-8')) : '—'; ?>
                </p>
            </div>
        </div>
        <?php } ?>
    <?php else: ?>
        <div class="sem-pedidos">
            <h3>Nenhum pedido em andamento</h3>
            <p>Não há pedidos aguardando retirada ou devolução no momento.</p>
        </div>
    <?php endif; ?>
</div>

<!-- POPUP CANCELAR PEDIDO -->
<div class="modal-cancelar" id="modalCancelar">
    <div class="modal-box">
        <h3>Cancelar pedido <span id="numPedidoCancelar"></span></h3>
        <p>Informe o motivo do cancelamento:</p>

        <form method="POST">
            <input type="hidden" name="idpedido" id="idPedidoCancelar">
            <input type="hidden" name="acao" value="cancelar">

            <textarea name="motivo" required maxlength="255"
                      placeholder="Ex.: usuário desistiu, componente indisponível..."></textarea>

            <div class="botoes">
                <button type="submit" class="btn-cancelar-pedido">Confirmar cancelamento</button>
                <button type="button" class="btn-voltar-modal" onclick="fecharCancelar()">Voltar</button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirCancelar(id) {
    document.getElementById("idPedidoCancelar").value = id;
    document.getElementById("numPedidoCancelar").innerText = "#" + id;
    document.getElementById("modalCancelar").style.display = "flex";
}
function fecharCancelar() {
    document.getElementById("modalCancelar").style.display = "none";
}
document.getElementById("modalCancelar").addEventListener("click", function (e) {
    if (e.target === this) fecharCancelar();
});
document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") fecharCancelar();
});
function filtrarPedidos() {
    const input = document.getElementById("pesquisa").value.toLowerCase();
    document.querySelectorAll(".pedido-item").forEach(pedido => {
        pedido.style.display = pedido.textContent.toLowerCase().includes(input) ? "block" : "none";
    });
}
</script>

<footer>
    <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
</footer>
</body>
</html>