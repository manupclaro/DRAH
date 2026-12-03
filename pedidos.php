<?php
date_default_timezone_set('America/Sao_Paulo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Identifica o usuário que está logado.
$id_usuario_logado = $_SESSION['id_user'] ?? $_SESSION['iduser'] ?? $_SESSION['usuario_id'] ?? null;
if (!$id_usuario_logado) {
    header("Location: login.php");
    exit();
}

// Usa a mesma conexão do restante do sistema (inclusive do painel administrativo).
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/historico_pedido_funcoes.php";
if (!isset($conexao) || !($conexao instanceof mysqli)) {
    die("Não foi possível estabelecer a conexão com o banco de dados.");
}
mysqli_set_charset($conexao, "utf8mb4");

if (!function_exists('formatarDataBR')) {
    function formatarDataBR($data) {
        if (empty($data) || $data === '0000-00-00 00:00:00' || $data === '0000-00-00') {
            return '—';
        }
        return date('d/m/Y', strtotime($data));
    }
}

function dataParaInput($data) {
    if (empty($data) || strpos((string)$data, '0000-00-00') === 0) {
        return '';
    }
    return date('Y-m-d', strtotime($data));
}

// Mensagem de retorno da página.
$mensagemPagina = $_SESSION['msg_pedidos'] ?? '';
unset($_SESSION['msg_pedidos']);
$mensagemCancelamento = $_SESSION['msg_cancelamento'] ?? '';
unset($_SESSION['msg_cancelamento']);

/* =========================================================
   CANCELAR PEDIDO
   ========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'cancelar') {
    $idPedidoCancelar = (int)($_POST['idpedido'] ?? 0);
    $motivoUsuario = trim($_POST['motivo'] ?? '');
    $motivoFinal = ($motivoUsuario === '')
        ? 'Cancelado pelo usuário.'
        : mb_substr('Cancelado pelo usuário: ' . $motivoUsuario, 0, 255);

    $transacaoIniciada = false;
    try {
        mysqli_begin_transaction($conexao);
        $transacaoIniciada = true;

        $stmtP = mysqli_prepare($conexao,
            "SELECT STATUSPEDIDO, OBSERVACOES FROM PEDIDO WHERE IDPEDIDO = ? AND IDUSER = ? FOR UPDATE");
        if (!$stmtP) {
            throw new Exception('Não foi possível consultar o pedido para cancelamento.');
        }
        mysqli_stmt_bind_param($stmtP, "ii", $idPedidoCancelar, $id_usuario_logado);
        mysqli_stmt_execute($stmtP);
        $resultadoP = mysqli_stmt_get_result($stmtP);
        $pedidoCancelar = mysqli_fetch_assoc($resultadoP);
        mysqli_stmt_close($stmtP);

        $statusNorm = mb_strtolower((string)($pedidoCancelar['STATUSPEDIDO'] ?? ''));
        $podeCancelar = ['pendente', 'pedido em análise', 'em análise', 'pedido aprovado'];

        if (!$pedidoCancelar || !in_array($statusNorm, $podeCancelar, true)) {
            throw new Exception('Este pedido não pode mais ser cancelado.');
        }

        // Garante que o estado anterior também fique preservado na linha do tempo.
        garantirHistoricoInicialPedido($conexao, $idPedidoCancelar);

        // Registra o motivo do cancelamento em OBSERVACOES, coluna já existente na tabela PEDIDO.
        $observacoesAntigas = trim((string)($pedidoCancelar['OBSERVACOES'] ?? ''));
        $registroCancelamento = '[CANCELAMENTO PELO USUÁRIO - ' . date('d/m/Y H:i') . "]\n" . $motivoFinal;
        $observacoesAtualizadas = ($observacoesAntigas !== '')
            ? $observacoesAntigas . "\n\n" . $registroCancelamento
            : $registroCancelamento;

        $stmtU = mysqli_prepare($conexao,
            "UPDATE PEDIDO SET STATUSPEDIDO = 'CANCELADO', OBSERVACOES = ? WHERE IDPEDIDO = ? AND IDUSER = ?");
        if (!$stmtU) {
            throw new Exception('Não foi possível preparar o cancelamento do pedido.');
        }
        mysqli_stmt_bind_param($stmtU, "sii", $observacoesAtualizadas, $idPedidoCancelar, $id_usuario_logado);
        if (!mysqli_stmt_execute($stmtU) || mysqli_stmt_affected_rows($stmtU) !== 1) {
            mysqli_stmt_close($stmtU);
            throw new Exception('Não foi possível cancelar o pedido.');
        }
        mysqli_stmt_close($stmtU);

        // Pedidos aprovados já tiveram o estoque baixado; ao cancelar, devolve os itens.
        if ($statusNorm === 'pedido aprovado') {
            $stmtE = mysqli_prepare($conexao,
                "UPDATE COMPONENTE c INNER JOIN PEDIDO_COMP pc ON pc.IDCOMP = c.IDCOMP SET c.QUANTIDADE = c.QUANTIDADE + pc.QUANTIDADE WHERE pc.IDPEDIDO = ?");
            mysqli_stmt_bind_param($stmtE, "i", $idPedidoCancelar);
            if (!mysqli_stmt_execute($stmtE)) {
                throw new Exception('Não foi possível devolver os itens ao estoque.');
            }
            mysqli_stmt_close($stmtE);

            $stmtH = mysqli_prepare($conexao,
                "INSERT INTO HISTORICO_COMPONENTE (IDCOMP, TIPO, QUANTIDADE, JUSTIFICATIVA)
                 SELECT pc.IDCOMP, 'ENTRADA', pc.QUANTIDADE,
                        CONCAT('Entrada referente ao cancelamento do pedido #', pc.IDPEDIDO)
                 FROM PEDIDO_COMP pc WHERE pc.IDPEDIDO = ?");
            mysqli_stmt_bind_param($stmtH, "i", $idPedidoCancelar);
            if (!mysqli_stmt_execute($stmtH)) {
                throw new Exception('Não foi possível registrar a devolução ao estoque.');
            }
            mysqli_stmt_close($stmtH);
        }

        registrarHistoricoPedido(
            $conexao,
            $idPedidoCancelar,
            'Pedido cancelado',
            'Usuário',
            $motivoFinal
        );

        mysqli_commit($conexao);
        $transacaoIniciada = false;
        $_SESSION['msg_cancelamento'] = 'Pedido cancelado com sucesso!';
    } catch (Throwable $e) {
        if ($transacaoIniciada) {
            mysqli_rollback($conexao);
        }
        error_log('Erro ao cancelar pedido #' . $idPedidoCancelar . ': ' . $e->getMessage());
        $_SESSION['msg_cancelamento'] = $e->getMessage() === 'Este pedido não pode mais ser cancelado.'
            ? $e->getMessage()
            : 'Não foi possível cancelar o pedido.';
    }

    header('Location: pedidos.php?pagina=' . max(1, (int)($_POST['pagina'] ?? 1)));
    exit();
}

/* =========================================================
   ENVIAR A ALTERAÇÃO SOLICITADA PELO ADMINISTRADOR
   ========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'enviar_alteracao') {
    $idPedidoAlterar = (int)($_POST['idpedido'] ?? 0);
    $dataRetirada = trim($_POST['data_retirada'] ?? '');
    $dataPrevista = trim($_POST['data_prevista'] ?? '');
    $justificativa = trim($_POST['justificativa'] ?? '');
    $observacoesUsuario = trim($_POST['observacoes'] ?? '');
    $idsComponentes = $_POST['idcomp'] ?? [];
    $quantidades = $_POST['quantidade'] ?? [];
    $paginaRetorno = max(1, (int)($_POST['pagina'] ?? 1));

    $transacaoIniciada = false;
    try {
        // As datas devem ser válidas; a retirada não pode ser anterior a hoje.
        $dataValida = static function ($data) {
            $d = DateTime::createFromFormat('!Y-m-d', $data, new DateTimeZone('America/Sao_Paulo'));
            return $d && $d->format('Y-m-d') === $data;
        };
        if (!$dataValida($dataRetirada) || !$dataValida($dataPrevista)) {
            throw new Exception('Informe datas válidas para retirada e devolução.');
        }
        $hoje = date('Y-m-d');
        if ($dataRetirada < $hoje) {
            throw new Exception('A data de retirada não pode ser anterior a hoje.');
        }
        if ($dataPrevista <= $dataRetirada) {
            throw new Exception('A data prevista de devolução deve ser posterior à data de retirada.');
        }
        if ($justificativa === '') {
            throw new Exception('A justificativa não pode ficar vazia.');
        }
        if (!is_array($idsComponentes) || !is_array($quantidades) || count($idsComponentes) !== count($quantidades) || count($idsComponentes) === 0) {
            throw new Exception('Mantenha pelo menos um componente no pedido.');
        }

        // Organiza os itens e impede quantidades inválidas ou componentes repetidos.
        $itensNovos = [];
        foreach ($idsComponentes as $indice => $idCompBruto) {
            $idComp = (int)$idCompBruto;
            $qtd = (int)($quantidades[$indice] ?? 0);
            if ($idComp <= 0 || $qtd < 1) {
                throw new Exception('Selecione um componente e informe uma quantidade maior que zero em cada linha.');
            }
            if (isset($itensNovos[$idComp])) {
                throw new Exception('Não repita o mesmo componente. Ajuste a quantidade na linha já existente.');
            }
            $itensNovos[$idComp] = $qtd;
        }

        mysqli_begin_transaction($conexao);
        $transacaoIniciada = true;

        // Confere novamente o dono e o status para impedir a edição de pedidos de terceiros
        // ou de pedidos que já saíram da etapa de alteração.
        $stmtPedido = mysqli_prepare($conexao,
            "SELECT STATUSPEDIDO, OBSERVACOES FROM PEDIDO WHERE IDPEDIDO = ? AND IDUSER = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmtPedido, "ii", $idPedidoAlterar, $id_usuario_logado);
        mysqli_stmt_execute($stmtPedido);
        $resultadoPedido = mysqli_stmt_get_result($stmtPedido);
        $pedidoAtual = mysqli_fetch_assoc($resultadoPedido);
        mysqli_stmt_close($stmtPedido);

        if (!$pedidoAtual || $pedidoAtual['STATUSPEDIDO'] !== 'Pedido em Alteração') {
            throw new Exception('Este pedido não está aguardando uma alteração sua. Atualize a página.');
        }

        // Confere o estoque real no banco: a quantidade solicitada não pode ultrapassá-lo.
        $stmtEstoque = mysqli_prepare($conexao,
            "SELECT NOME, QUANTIDADE FROM COMPONENTE WHERE IDCOMP = ? FOR UPDATE");
        foreach ($itensNovos as $idComp => $qtd) {
            mysqli_stmt_bind_param($stmtEstoque, "i", $idComp);
            mysqli_stmt_execute($stmtEstoque);
            $resultadoEstoque = mysqli_stmt_get_result($stmtEstoque);
            $componenteEstoque = mysqli_fetch_assoc($resultadoEstoque);
            if (!$componenteEstoque) {
                throw new Exception('Um dos componentes selecionados não está mais disponível no cadastro.');
            }
            $estoqueDisponivel = (int)$componenteEstoque['QUANTIDADE'];
            if ($qtd > $estoqueDisponivel) {
                throw new Exception('Estoque insuficiente para ' . $componenteEstoque['NOME'] .
                    '. Quantidade solicitada: ' . $qtd . '; disponível no momento: ' . $estoqueDisponivel . '.');
            }
        }
        mysqli_stmt_close($stmtEstoque);

        // Separa as observações anteriores da solicitação do administrador para preservá-la.
        $observacoesAntigas = (string)($pedidoAtual['OBSERVACOES'] ?? '');
        $marcadorAdmin = '[SOLICITAÇÃO DE ALTERAÇÃO DO ADMINISTRADOR]';
        $posMarcador = strpos($observacoesAntigas, $marcadorAdmin);
        if ($posMarcador !== false) {
            $solicitacaoAdmin = trim(substr($observacoesAntigas, $posMarcador));
        } else {
            $solicitacaoAdmin = '';
        }

        $novasObservacoes = $observacoesUsuario;
        if ($solicitacaoAdmin !== '') {
            $novasObservacoes .= ($novasObservacoes !== '' ? "\n\n" : '') . $solicitacaoAdmin;
        }

        $novoStatus = 'Pedido em Análise';
        $stmtAtualizar = mysqli_prepare($conexao,
            "UPDATE PEDIDO
             SET STATUSPEDIDO = ?, DATA_RETIRADA = ?, DATA_PREVIADEV = ?, JUSTIFICATIVA = ?, OBSERVACOES = ?
             WHERE IDPEDIDO = ? AND IDUSER = ? AND STATUSPEDIDO = 'Pedido em Alteração'");
        mysqli_stmt_bind_param($stmtAtualizar, "sssssii", $novoStatus, $dataRetirada, $dataPrevista, $justificativa, $novasObservacoes, $idPedidoAlterar, $id_usuario_logado);
        if (!mysqli_stmt_execute($stmtAtualizar) || mysqli_stmt_affected_rows($stmtAtualizar) !== 1) {
            throw new Exception('Não foi possível atualizar os dados do pedido.');
        }
        mysqli_stmt_close($stmtAtualizar);

        // Troca os itens vinculados ao pedido pelos itens informados na edição.
        $stmtExcluir = mysqli_prepare($conexao, "DELETE FROM PEDIDO_COMP WHERE IDPEDIDO = ?");
        mysqli_stmt_bind_param($stmtExcluir, "i", $idPedidoAlterar);
        if (!mysqli_stmt_execute($stmtExcluir)) {
            throw new Exception('Não foi possível atualizar os componentes do pedido.');
        }
        mysqli_stmt_close($stmtExcluir);

        $stmtInserir = mysqli_prepare($conexao,
            "INSERT INTO PEDIDO_COMP (IDPEDIDO, IDCOMP, QUANTIDADE) VALUES (?, ?, ?)");
        foreach ($itensNovos as $idComp => $qtd) {
            mysqli_stmt_bind_param($stmtInserir, "iii", $idPedidoAlterar, $idComp, $qtd);
            if (!mysqli_stmt_execute($stmtInserir)) {
                throw new Exception('Não foi possível atualizar um dos componentes do pedido.');
            }
        }
        mysqli_stmt_close($stmtInserir);

        mysqli_commit($conexao);
        $transacaoIniciada = false;
        $_SESSION['msg_pedidos'] = 'Alterações enviadas com sucesso! Seu pedido voltou para análise do administrador.';
        header('Location: pedidos.php?pagina=' . $paginaRetorno);
        exit();

    } catch (Throwable $e) {
        if ($transacaoIniciada) {
            mysqli_rollback($conexao);
        }
        $_SESSION['msg_pedidos'] = $e->getMessage();
        header('Location: pedidos.php?pagina=' . $paginaRetorno);
        exit();
    }
}

/* =========================================================
   PAGINAÇÃO E CONSULTA DOS PEDIDOS
   ========================================================= */
$porPagina = 5;
$pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;

$stmtTotal = mysqli_prepare($conexao, "SELECT COUNT(*) AS TOTAL FROM PEDIDO WHERE IDUSER = ?");
mysqli_stmt_bind_param($stmtTotal, "i", $id_usuario_logado);
mysqli_stmt_execute($stmtTotal);
$resultadoTotal = mysqli_stmt_get_result($stmtTotal);
$totalRegistros = (int)(mysqli_fetch_assoc($resultadoTotal)['TOTAL'] ?? 0);
mysqli_stmt_close($stmtTotal);

$totalPaginas = max(1, (int)ceil($totalRegistros / $porPagina));
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $porPagina;

$sql = "SELECT
            p.*,
            GROUP_CONCAT(c.NOME ORDER BY c.NOME SEPARATOR ', ') AS COMPONENTES_LISTA,
            COALESCE(SUM(pc.QUANTIDADE), 0) AS TOTAL_ITENS
        FROM PEDIDO p
        LEFT JOIN PEDIDO_COMP pc ON p.IDPEDIDO = pc.IDPEDIDO
        LEFT JOIN COMPONENTE c ON pc.IDCOMP = c.IDCOMP
        WHERE p.IDUSER = ?
        GROUP BY p.IDPEDIDO
        ORDER BY p.DATA_PEDIDO DESC
        LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexao, $sql);
mysqli_stmt_bind_param($stmt, "iii", $id_usuario_logado, $porPagina, $offset);
mysqli_stmt_execute($stmt);
$resultadoPedidos = mysqli_stmt_get_result($stmt);
$pedidos = [];
while ($linha = mysqli_fetch_assoc($resultadoPedidos)) {
    $pedidos[] = $linha;
}
mysqli_stmt_close($stmt);

// Busca todos os componentes para permitir a troca ou inclusão de itens.
$componentesCatalogo = [];
$resultadoCatalogo = mysqli_query($conexao, "SELECT IDCOMP, NOME, QUANTIDADE FROM COMPONENTE ORDER BY NOME");
if ($resultadoCatalogo) {
    while ($linha = mysqli_fetch_assoc($resultadoCatalogo)) {
        $componentesCatalogo[] = $linha;
    }
}

// Carrega os itens de cada pedido exibido na página atual.
foreach ($pedidos as &$pedidoAtualLista) {
    $pedidoAtualLista['ITENS'] = [];
    $idAtual = (int)$pedidoAtualLista['IDPEDIDO'];
    $stmtItens = mysqli_prepare($conexao,
        "SELECT pc.IDCOMP, pc.QUANTIDADE, c.NOME, c.QUANTIDADE AS ESTOQUE_DISPONIVEL
         FROM PEDIDO_COMP pc
         INNER JOIN COMPONENTE c ON c.IDCOMP = pc.IDCOMP
         WHERE pc.IDPEDIDO = ? ORDER BY c.NOME");
    mysqli_stmt_bind_param($stmtItens, "i", $idAtual);
    mysqli_stmt_execute($stmtItens);
    $resultadoItens = mysqli_stmt_get_result($stmtItens);
    while ($item = mysqli_fetch_assoc($resultadoItens)) {
        $pedidoAtualLista['ITENS'][] = $item;
    }
    mysqli_stmt_close($stmtItens);
}
unset($pedidoAtualLista);

$status_classes = [
    'Pendente' => 'status-ana',
    'Pedido em Análise' => 'status-ana',
    'Em Análise' => 'status-ana',
    'Pedido em Alteração' => 'status-alteracao',
    'Aprovado' => 'status-aprov',
    'Pedido Aprovado' => 'status-aprov',
    'Devolvido' => 'status-dev',
    'DEVOLVIDO' => 'status-dev',
    'Retirado' => 'status-anda',
    'RETIRADO' => 'status-anda',
    'Recusado' => 'status-recus',
    'Pedido Recusado' => 'status-recus',
    'CANCELADO' => 'status-canc'
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Meus Pedidos | DRAH</title>
  <style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: #ffb084;
        color: #333;
        min-height: 100vh;
        padding-top: 100px;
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
        background: #ED5721;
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
        background: #ff7f50;
        color: white;
        border: none;
        padding: 10px 22px;
        border-radius: 20px;
        font-weight: 600;
        text-decoration: none !important;
    }

    .menu-superior a:hover {
        background: #ED5721;
    }

    .menu-superior a.active {
        background: white;
        color: #ED5721;
    }

    .wrap {
        max-width: 920px;
        margin: 0 auto 40px auto;
        padding: 0 20px;
    }

    .card {
        width: 100%;
        background: #ffffff;
        border-radius: 16px;
        padding: 28px;
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    h1 { 
        margin: 0; 
        font-size: 24px; 
        text-align: center;
        color: #ED5721;
        padding-bottom: 10px;
        border-bottom: 2px solid #ffb084;
    }

    .pedido {
        background: white;
        border: 1px solid #ffd8c4;
        border-radius: 14px;
        padding: 20px;
    }

    .pedido-header { 
        display: flex; 
        align-items: center; 
        margin-bottom: 14px; 
    }
    
    .pedido-header strong { 
        font-weight: 700; 
        font-size: 16px;
    }

    .badges {
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .badges span {
        padding: 6px 12px;
        font-size: 13px;
        font-weight: 600;
        color: white;
        border-radius: 10px;
    }

    /* Cores de status */
    .status-dev   { background: #4a90e2; }
    .status-aprov { background: #2ecc71; }
    .status-recus { background: #e74c3c; }
    .status-anda  { background: #f39c12; }
    .status-ana   { background: #9b59b6; }

    .grid { 
        display: grid; 
        grid-template-columns: 1fr 1fr; 
        gap: 14px; 
        margin-top: 10px; 
    }
    
    label { 
        display: block; 
        font-size: 13px; 
        color: #666; 
        margin-bottom: 4px; 
        font-weight: 600;
    }
    
    .info { 
        font-size: 14px; 
        padding: 10px; 
        border-radius: 8px; 
        background: white; 
        border: 1px solid #999; 
        min-height: 40px; 
    }

    @media (max-width: 700px) { 
        .grid { grid-template-columns: 1fr; } 
    }

    footer {
        font-size: 12px;
        color: #333;
        text-align: center;
        margin-top: 30px;
        margin-bottom: 20px;
    }
  
    /* CANCELAR PEDIDO */
    .status-canc { background: #7f8c8d; }

    .btn-cancelar-pedido {
        background: #fff;
        color: #b3261e;
        font-weight: 700;
        padding: 9px 18px;
        border-radius: 20px;
        border: 2px solid #b3261e;
        cursor: pointer;
    }
    .btn-cancelar-pedido:hover { background: #b3261e; color: white; }

    .msg-cancelamento {
        background: #d4edda;
        color: #155724;
        padding: 12px;
        border-radius: 10px;
        font-weight: bold;
        text-align: center;
    }

    .modal-cancelar {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 3000;
        background: rgba(0,0,0,0.6);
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
    .modal-cancelar h3 { color: #b3261e; margin-bottom: 12px; }
    .modal-cancelar textarea {
        width: 100%;
        min-height: 90px;
        padding: 12px;
        border: 2px solid #ccc;
        border-radius: 10px;
        resize: vertical;
        font-family: inherit;
        margin: 10px 0;
    }
    .modal-cancelar .botoes { display: flex; gap: 10px; }
    .modal-cancelar .botoes button { flex: 1; }
    .btn-voltar-modal {
        background: #fff;
        color: #333;
        font-weight: 700;
        padding: 9px 18px;
        border-radius: 20px;
        border: 2px solid #999;
        cursor: pointer;
    }

    /* PAGINAÇÃO */
    .paginacao {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 10px;
        margin: 35px 0;
        flex-wrap: wrap;
    }

    .paginacao a {
        display: flex;
        justify-content: center;
        align-items: center;
        min-width: 42px;
        height: 42px;
        padding: 0 14px;
        background: white;
        color: #ED5721;
        border: 2px solid #ffb084;
        border-radius: 10px;
        text-decoration: none;
        font-weight: bold;
    }

    .paginacao a:hover {
        background: #ff7f50;
        color: white;
        border-color: #ff7f50;
    }

    .paginacao span.ativa {
        display: flex;
        justify-content: center;
        align-items: center;
        min-width: 42px;
        height: 42px;
        padding: 0 14px;
        background: #ED5721;
        color: white;
        border: 2px solid #ED5721;
        border-radius: 10px;
        font-weight: bold;
    }

    .paginacao .desativado {
        opacity: 0.4;
        pointer-events: none;
    }



    .msg-cancelamento { background: #fff1e9; border: 1px solid #ffd8c4; color: #b83c12; }

    /* EDIÇÃO DO PEDIDO SOLICITADA PELO ADMINISTRADOR */
    .status-alteracao { background: #ED5721; }
    .aviso-alteracao {
        background: #fff1e9;
        border: 1px solid #ffd8c4;
        border-left: 5px solid #ED5721;
        color: #b83c12;
        padding: 14px 16px;
        border-radius: 10px;
        margin: 4px 0 16px;
        line-height: 1.5;
    }
    .aviso-alteracao strong { display: block; margin-bottom: 5px; }
    .form-alteracao-pedido { margin: 0; }
    .campo-edicao { display: none; width: 100%; }
    .form-alteracao-pedido.editando .visualizacao { display: none; }
    .form-alteracao-pedido.editando .campo-edicao { display: block; }
    .campo-edicao, .campo-edicao select, .campo-edicao input, .campo-edicao textarea {
        font: inherit;
    }
    .campo-edicao input, .campo-edicao select, .campo-edicao textarea {
        width: 100%;
        min-height: 40px;
        padding: 9px 11px;
        border: 1.5px solid #ffd8c4;
        border-radius: 8px;
        background: #fff;
        color: #333;
    }
    .campo-edicao textarea { min-height: 88px; resize: vertical; }
    .lista-componentes { display: flex; flex-direction: column; gap: 9px; }
    .linha-componente { display: grid; grid-template-columns: minmax(0, 1fr) 95px auto; gap: 8px; align-items: center; }
    .btn-alterar-pedido, .btn-enviar-alteracao, .btn-cancelar-edicao, .btn-adicionar-componente, .btn-remover-componente {
        border-radius: 20px;
        padding: 9px 17px;
        font-weight: 700;
        cursor: pointer;
        font-family: inherit;
        transition: .2s;
    }
    .btn-alterar-pedido { background: #fff1e9; color: #b83c12; border: 2px solid #ED5721; }
    .btn-alterar-pedido:hover, .btn-enviar-alteracao:hover { background: #ED5721; color: white; }
    .btn-enviar-alteracao { background: #ED5721; color: white; border: 2px solid #ED5721; }
    .btn-cancelar-edicao { background: white; color: #555; border: 2px solid #999; }
    .btn-cancelar-edicao:hover { background: #eee; }
    .btn-adicionar-componente { margin-top: 9px; background: #fff1e9; color: #b83c12; border: 1px solid #ED5721; padding: 7px 13px; }
    .btn-remover-componente { background: #fff; color: #b3261e; border: 1px solid #b3261e; padding: 7px 10px; font-size: 12px; }
    .acoes-pedido { display: flex; justify-content: flex-end; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
    .acoes-edicao { display: none; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
    .form-alteracao-pedido.editando .acoes-edicao { display: flex; }
    .form-alteracao-pedido.editando .btn-alterar-pedido { display: none; }
    .ajuda-edicao { display: block; font-size: 12px; color: #666; margin-top: 6px; }
    .estoque-disponivel { grid-column: 1 / -1; color: #666; font-size: 12px; margin-top: -5px; }
    .quantidade-total-atualizada { font-weight: 700; color: #ED5721; }
    @media (max-width: 600px) {
        .linha-componente { grid-template-columns: 1fr 85px; }
        .linha-componente .btn-remover-componente { grid-column: 1 / -1; }
        .acoes-pedido, .acoes-edicao { justify-content: stretch; }
        .acoes-pedido button, .acoes-edicao button { flex: 1; }
    }

</style>
</head>
<body>
    <!-- HEADER -->
    <header>
        <div class="logo">
            <a href="index_padrao.php"><img src="imagens/logo_branco.png" alt="Devolução e Reserva de Aparelhos de Hardware"></a>
        </div>
        <nav class="menu-superior">
            <a href="index_padrao.php">Início</a>
            <a href="perfil.php">Perfil</a> 
            <a href="pedidos.php" class="active">Meus Pedidos</a> 
            <a href="carrinho.php">Carrinho</a> 
            <a href="logout.php">Logout</a>  
        </nav>
    </header>

    <!-- Conteúdo Principal -->
    <div class="wrap">
        <section class="card">
            <h1>Meus Pedidos</h1>

            <?php if (!empty($mensagemCancelamento)): ?>
                <div class="msg-cancelamento"><?= htmlspecialchars($mensagemCancelamento) ?></div>
            <?php endif; ?>

            <?php if (!empty($mensagemPagina)): ?>
                <div class="msg-cancelamento"><?= htmlspecialchars($mensagemPagina) ?></div>
            <?php endif; ?>

            <?php if (empty($pedidos)): ?>
                <p style="text-align:center; color: #666; padding: 40px 0;">Você ainda não realizou nenhum pedido ou reserva.</p>
            <?php else: ?>
                <?php foreach ($pedidos as $pedido): ?>
<?php
                    $statusAtual = mb_strtolower((string)$pedido['STATUSPEDIDO']);
                    $podeAlterar = ($statusAtual === 'pedido em alteração');
                    $observacoesCompletas = (string)($pedido['OBSERVACOES'] ?? '');
                    $marcadorAdmin = '[SOLICITAÇÃO DE ALTERAÇÃO DO ADMINISTRADOR]';
                    $posMarcadorAdmin = strpos($observacoesCompletas, $marcadorAdmin);
                    $solicitacaoAdmin = ($posMarcadorAdmin !== false)
                        ? trim(substr($observacoesCompletas, $posMarcadorAdmin + strlen($marcadorAdmin)))
                        : '';
                    $observacoesUsuario = ($posMarcadorAdmin !== false)
                        ? trim(substr($observacoesCompletas, 0, $posMarcadorAdmin))
                        : trim($observacoesCompletas);
                    $classe_status = $status_classes[$pedido['STATUSPEDIDO']] ?? 'status-ana';
                ?>
            <div class="pedido">
                <div class="pedido-header">
                    <strong>Pedido #<?= sprintf('%04d', $pedido['IDPEDIDO']) ?></strong>
                    <div class="badges">
                        <span class="<?= $classe_status ?>"><?= htmlspecialchars($pedido['STATUSPEDIDO']) ?></span>
                        <?php if ($pedido['STATUSPEDIDO'] === 'Devolvido' || $pedido['STATUSPEDIDO'] === 'DEVOLVIDO'): ?>
                            <span class="comprovante">Comprovante</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($podeAlterar): ?>
                    <div class="aviso-alteracao">
                        <strong>O administrador solicitou uma alteração neste pedido:</strong>
                        <?= $solicitacaoAdmin !== '' ? nl2br(htmlspecialchars($solicitacaoAdmin)) : 'Revise os dados do pedido e envie as alterações solicitadas.' ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="form-alteracao-pedido">
                    <input type="hidden" name="acao" value="enviar_alteracao">
                    <input type="hidden" name="idpedido" value="<?= (int)$pedido['IDPEDIDO'] ?>">
                    <input type="hidden" name="pagina" value="<?= (int)$pagina ?>">

                    <div class="grid">
                        <div>
                            <label>Componentes</label>
                            <div class="info visualizacao"><?= htmlspecialchars($pedido['COMPONENTES_LISTA'] ?? 'Nenhum componente') ?></div>
                            <?php if ($podeAlterar): ?>
                                <div class="campo-edicao">
                                    <div class="lista-componentes">
                                        <?php foreach ($pedido['ITENS'] as $item): ?>
                                            <div class="linha-componente">
                                                <select name="idcomp[]" required>
                                                    <option value="">Selecione um componente</option>
                                                    <?php foreach ($componentesCatalogo as $opcao): ?>
                                                        <option value="<?= (int)$opcao['IDCOMP'] ?>" data-estoque="<?= (int)$opcao['QUANTIDADE'] ?>" <?= (int)$opcao['IDCOMP'] === (int)$item['IDCOMP'] ? 'selected' : '' ?>><?= htmlspecialchars($opcao['NOME']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="number" name="quantidade[]" min="1" max="<?= (int)$item['ESTOQUE_DISPONIVEL'] ?>" step="1" value="<?= (int)$item['QUANTIDADE'] ?>" required aria-label="Quantidade">
                                                <button type="button" class="btn-remover-componente" onclick="removerComponente(this)">Remover</button>
                                                <small class="estoque-disponivel">Estoque disponível: <?= (int)$item['ESTOQUE_DISPONIVEL'] ?> <?= (int)$item['ESTOQUE_DISPONIVEL'] === 1 ? 'unidade' : 'unidades' ?></small>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="button" class="btn-adicionar-componente" onclick="adicionarComponente(this)">+ Adicionar componente</button>
                                    <small class="ajuda-edicao">O limite de cada componente é a quantidade disponível em estoque.</small>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label>Quantidade total</label>
                            <div class="info visualizacao"><?= (int)$pedido['TOTAL_ITENS'] ?> <?= (int)$pedido['TOTAL_ITENS'] === 1 ? 'item' : 'itens' ?></div>
                            <?php if ($podeAlterar): ?>
                                <div class="info campo-edicao quantidade-total-atualizada" aria-live="polite">Quantidade total na edição: <?= (int)$pedido['TOTAL_ITENS'] ?> <?= (int)$pedido['TOTAL_ITENS'] === 1 ? 'item' : 'itens' ?></div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label>Data de retirada</label>
                            <div class="info visualizacao"><?= formatarDataBR($pedido['DATA_RETIRADA'] ?? null) ?></div>
                            <?php if ($podeAlterar): ?>
                                <div class="campo-edicao">
                                    <input type="date" name="data_retirada" value="<?= htmlspecialchars(dataParaInput($pedido['DATA_RETIRADA'] ?? '')) ?>" min="<?= date('Y-m-d') ?>" required>
                                    <small class="ajuda-edicao">A data de retirada deve ser hoje ou uma data futura.</small>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label>Data de devolução</label>
                            <div class="info visualizacao">
                                <?php
                                    if (!empty($pedido['DATA_DEVOLUCAO']) && $pedido['DATA_DEVOLUCAO'] !== '0000-00-00') {
                                        echo formatarDataBR($pedido['DATA_DEVOLUCAO']) . ' (Real)';
                                    } else {
                                        echo formatarDataBR($pedido['DATA_PREVIADEV'] ?? null) . ' (Prevista)';
                                    }
                                ?>
                            </div>
                            <?php if ($podeAlterar): ?>
                                <div class="campo-edicao">
                                    <input type="date" name="data_prevista" value="<?= htmlspecialchars(dataParaInput($pedido['DATA_PREVIADEV'] ?? '')) ?>" min="<?= date('Y-m-d', strtotime((dataParaInput($pedido['DATA_RETIRADA'] ?? '') ?: date('Y-m-d')) . ' +1 day')) ?>" required>
                                    <small class="ajuda-edicao">A devolução deve ocorrer depois da data de retirada.</small>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label>Estado do componente devolvido</label>
                            <div class="info"><?= htmlspecialchars($pedido['ESTADO_COMPONENTE'] ?? $pedido['ESTADO_DEV'] ?? '—') ?></div>
                        </div>

                        <div>
                            <label>Justificativa</label>
                            <div class="info visualizacao"><?= htmlspecialchars($pedido['JUSTIFICATIVA'] ?? '—') ?></div>
                            <?php if ($podeAlterar): ?>
                                <textarea class="campo-edicao" name="justificativa" required><?= htmlspecialchars($pedido['JUSTIFICATIVA'] ?? '') ?></textarea>
                            <?php endif; ?>
                        </div>

                        <div style="grid-column: span 2;">
                            <label>Observações</label>
                            <div class="info visualizacao"><?= $observacoesUsuario !== '' ? nl2br(htmlspecialchars($observacoesUsuario)) : 'Nenhuma observação registrada.' ?></div>
                            <?php if ($podeAlterar): ?>
                                <textarea class="campo-edicao" name="observacoes" placeholder="Acrescente ou atualize suas observações..."><?= htmlspecialchars($observacoesUsuario) ?></textarea>
                                <small class="ajuda-edicao">A solicitação escrita pelo administrador será mantida no pedido.</small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($podeAlterar): ?>
                        <div class="acoes-pedido">
                            <button type="button" class="btn-alterar-pedido" onclick="ativarEdicao(this)">Alterar pedido</button>
                            <div class="acoes-edicao">
                                <button type="submit" class="btn-enviar-alteracao" onclick="return confirm('Enviar as alterações para o administrador analisar?')">Enviar para análise</button>
                                <button type="button" class="btn-cancelar-edicao" onclick="cancelarEdicao(this)">Cancelar</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </form>

                <?php if (in_array($statusAtual, ['pendente', 'pedido em análise', 'em análise', 'pedido aprovado'], true)): ?>
                    <div style="margin-top:14px; text-align:right;">
                        <button type="button" class="btn-cancelar-pedido" onclick="abrirCancelar(<?= (int)$pedido['IDPEDIDO'] ?>)">Cancelar pedido</button>
                    </div>
                <?php endif; ?>
            </div>
<?php endforeach; ?>
            <?php endif; ?>

            <?php if ($totalPaginas > 1): ?>
                <div class="paginacao">
                    <!-- ANTERIOR -->
                    <?php if ($pagina > 1): ?>
                        <a href="?pagina=<?= $pagina - 1 ?>">&laquo; Anterior</a>
                    <?php endif; ?>

                    <!-- NÚMEROS -->
                    <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                        <?php if ($i == $pagina): ?>
                            <span class="ativa"><?= $i ?></span>
                        <?php else: ?>
                            <a href="?pagina=<?= $i ?>">
                                <?= $i ?>
                            </a>
                        <?php endif; ?>

                    <?php endfor; ?>

                    <!-- PRÓXIMA -->
                    <?php if ($pagina < $totalPaginas): ?>
                        <a href="?pagina=<?= $pagina + 1 ?>">Próxima &raquo;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <footer>Copyright © 2026 - 2MB | DRAH - Devolução e Reserva de Aparelhos de Hardware</footer>
    </div>

    <!-- MODELO PARA ADICIONAR COMPONENTES DURANTE A EDIÇÃO -->
    <template id="templateComponente">
        <div class="linha-componente">
            <select name="idcomp[]" required>
                <option value="">Selecione um componente</option>
                <?php foreach ($componentesCatalogo as $opcao): ?>
                    <option value="<?= (int)$opcao['IDCOMP'] ?>" data-estoque="<?= (int)$opcao['QUANTIDADE'] ?>"><?= htmlspecialchars($opcao['NOME']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="quantidade[]" min="1" max="0" step="1" value="1" required aria-label="Quantidade">
            <button type="button" class="btn-remover-componente" onclick="removerComponente(this)">Remover</button>
            <small class="estoque-disponivel">Selecione um componente para ver o estoque disponível.</small>
        </div>
    </template>

<!-- POPUP CANCELAR PEDIDO -->
    <div class="modal-cancelar" id="modalCancelar">
        <div class="modal-box">
            <h3>Cancelar pedido <span id="numPedidoCancelar"></span></h3>
            <p>Tem certeza? Se quiser, conte o motivo (opcional):</p>

            <form method="POST">
                <input type="hidden" name="acao" value="cancelar">
                <input type="hidden" name="idpedido" id="idPedidoCancelar">
                <input type="hidden" name="pagina" value="<?= (int)$pagina ?>">

                <textarea name="motivo" maxlength="200" placeholder="Ex.: não preciso mais dos componentes..."></textarea>

                <div class="botoes">
                    <button type="submit" class="btn-cancelar-pedido">Confirmar cancelamento</button>
                    <button type="button" class="btn-voltar-modal" onclick="fecharCancelar()">Voltar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function atualizarQuantidadeTotal(formulario) {
            if (!formulario) return;
            const saida = formulario.querySelector('.quantidade-total-atualizada');
            if (!saida) return;
            let total = 0;
            formulario.querySelectorAll('.linha-componente').forEach(linha => {
                const componente = linha.querySelector('select[name="idcomp[]"]');
                const campo = linha.querySelector('input[name="quantidade[]"]');
                if (componente && componente.value && campo) {
                    total += Math.max(0, parseInt(campo.value, 10) || 0);
                }
            });
            saida.textContent = 'Quantidade total na edição: ' + total + (total === 1 ? ' item' : ' itens');
        }

        function atualizarLimiteEstoque(linha, avisar = false) {
            const select = linha.querySelector('select[name="idcomp[]"]');
            const quantidade = linha.querySelector('input[name="quantidade[]"]');
            const textoEstoque = linha.querySelector('.estoque-disponivel');
            if (!select || !quantidade) return;

            const opcao = select.options[select.selectedIndex];
            const estoque = opcao && opcao.value ? parseInt(opcao.dataset.estoque || '0', 10) : 0;
            quantidade.max = String(estoque);
            quantidade.setCustomValidity('');

            if (textoEstoque) {
                textoEstoque.textContent = opcao && opcao.value
                    ? 'Estoque disponível: ' + estoque + (estoque === 1 ? ' unidade' : ' unidades')
                    : 'Selecione um componente para ver o estoque disponível.';
            }

            const valor = parseInt(quantidade.value || '0', 10);
            if (opcao && opcao.value && valor > estoque) {
                quantidade.setCustomValidity('O estoque disponível deste componente é de ' + estoque + ' unidade(s).');
                if (avisar) {
                    alert('A quantidade solicitada ultrapassa o estoque. O máximo disponível é ' + estoque + '.');
                    quantidade.value = estoque > 0 ? String(estoque) : '';
                    quantidade.setCustomValidity('');
                }
            } else if (opcao && opcao.value && estoque < 1) {
                quantidade.setCustomValidity('Este componente está sem estoque. Escolha outro componente.');
            }
        }

        function configurarLinhaComponente(linha) {
            const select = linha.querySelector('select[name="idcomp[]"]');
            const quantidade = linha.querySelector('input[name="quantidade[]"]');
            if (!select || !quantidade || linha.dataset.configurada === 'sim') return;
            linha.dataset.configurada = 'sim';

            select.addEventListener('change', function () {
                const lista = linha.closest('.lista-componentes');
                const repetido = lista && Array.from(lista.querySelectorAll('select[name="idcomp[]"]'))
                    .some(outro => outro !== select && outro.value && outro.value === select.value);
                if (repetido) {
                    alert('Esse componente já foi adicionado. Altere a quantidade na linha existente.');
                    select.value = '';
                }
                atualizarLimiteEstoque(linha, true);
                atualizarQuantidadeTotal(linha.closest('.form-alteracao-pedido'));
            });

            quantidade.addEventListener('input', function () {
                atualizarLimiteEstoque(linha);
                atualizarQuantidadeTotal(linha.closest('.form-alteracao-pedido'));
            });
            atualizarLimiteEstoque(linha);
        }

        function ativarEdicao(botao) {
            const formulario = botao.closest('.form-alteracao-pedido');
            if (formulario) formulario.classList.add('editando');
        }

        function cancelarEdicao(botao) {
            const formulario = botao.closest('.form-alteracao-pedido');
            if (!formulario) return;
            formulario.reset();
            formulario.classList.remove('editando');
            formulario.querySelectorAll('.linha-componente').forEach(linha => atualizarLimiteEstoque(linha));
            atualizarMinimoDevolucao(formulario);
            atualizarQuantidadeTotal(formulario);
        }

        function adicionarComponente(botao) {
            const formulario = botao.closest('.form-alteracao-pedido');
            const modelo = document.getElementById('templateComponente');
            const lista = formulario ? formulario.querySelector('.lista-componentes') : null;
            if (!lista || !modelo) return;
            lista.appendChild(modelo.content.cloneNode(true));
            configurarLinhaComponente(lista.lastElementChild);
            atualizarQuantidadeTotal(formulario);
        }

        function removerComponente(botao) {
            const lista = botao.closest('.lista-componentes');
            if (!lista) return;
            if (lista.querySelectorAll('.linha-componente').length <= 1) {
                alert('O pedido precisa ter pelo menos um componente.');
                return;
            }
            const formulario = botao.closest('.form-alteracao-pedido');
            botao.closest('.linha-componente').remove();
            atualizarQuantidadeTotal(formulario);
        }

        function atualizarMinimoDevolucao(formulario) {
            const retirada = formulario.querySelector('input[name="data_retirada"]');
            const devolucao = formulario.querySelector('input[name="data_prevista"]');
            if (!retirada || !devolucao) return;

            if (retirada.value) {
                const partes = retirada.value.split('-').map(Number);
                const diaSeguinte = new Date(partes[0], partes[1] - 1, partes[2]);
                diaSeguinte.setDate(diaSeguinte.getDate() + 1);
                const minimo = diaSeguinte.getFullYear() + '-' +
                    String(diaSeguinte.getMonth() + 1).padStart(2, '0') + '-' +
                    String(diaSeguinte.getDate()).padStart(2, '0');
                devolucao.min = minimo;

                if (devolucao.value && devolucao.value <= retirada.value) {
                    devolucao.value = '';
                }
            } else {
                devolucao.removeAttribute('min');
            }
        }

        document.querySelectorAll('.form-alteracao-pedido').forEach(formulario => {
            formulario.querySelectorAll('.linha-componente').forEach(configurarLinhaComponente);
            atualizarQuantidadeTotal(formulario);
            atualizarMinimoDevolucao(formulario);

            const campoRetirada = formulario.querySelector('input[name="data_retirada"]');
            campoRetirada.addEventListener('change', function () {
                atualizarMinimoDevolucao(formulario);
            });

            formulario.addEventListener('submit', function (evento) {
                const retirada = this.querySelector('input[name="data_retirada"]').value;
                const devolucao = this.querySelector('input[name="data_prevista"]').value;
                if (!retirada || retirada < '<?= date('Y-m-d') ?>') {
                    evento.preventDefault();
                    alert('A data de retirada não pode ser anterior a hoje.');
                    return;
                }
                if (!devolucao || devolucao <= retirada) {
                    evento.preventDefault();
                    alert('A data prevista de devolução deve ser posterior à data de retirada.');
                    return;
                }
                for (const campo of this.querySelectorAll('input[name="quantidade[]"]')) {
                    if (!campo.checkValidity()) {
                        evento.preventDefault();
                        campo.reportValidity();
                        return;
                    }
                }
            });
        });

        function abrirCancelar(id) {
            document.getElementById("idPedidoCancelar").value = id;
            document.getElementById("numPedidoCancelar").innerText = "#" + String(id).padStart(4, "0");
            document.getElementById("modalCancelar").style.display = "flex";
        }

        function fecharCancelar() {
            document.getElementById("modalCancelar").style.display = "none";
        }

        document.getElementById("modalCancelar").addEventListener("click",  function (e) {
            if (e.target === this) fecharCancelar();
        });
        
        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") fecharCancelar();
        });
    </script>
</body>
</html>