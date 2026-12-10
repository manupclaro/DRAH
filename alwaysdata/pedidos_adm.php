<?php
date_default_timezone_set('America/Sao_Paulo');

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
if (!isset($conexao) || !($conexao instanceof mysqli)) {
    die("Não foi possível estabelecer a conexão com o banco de dados.");
}
mysqli_set_charset($conexao, "utf8mb4");

if (!function_exists('h')) {
    function h($valor) {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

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

        // Guarda o motivo em OBSERVACOES, sem depender de colunas extras na tabela PEDIDO.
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

    header('Location: pedidos_adm.php?pagina=' . max(1, (int)($_POST['pagina'] ?? 1)));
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
        // As datas devem ser válidas; a retirada não pode ser anterior a hoje,
        // e a devolução pode ser no mesmo dia da retirada ou em uma data posterior.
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
        if ($dataPrevista < $dataRetirada) {
            throw new Exception('A data prevista de devolução não pode ser anterior à data de retirada.');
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

        // Preserva a versão que o usuário recebeu antes de editar o pedido.
        garantirHistoricoInicialPedido($conexao, $idPedidoAlterar);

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

        registrarHistoricoPedido(
            $conexao,
            $idPedidoAlterar,
            'Alteração enviada pelo usuário',
            'Usuário',
            'O usuário atualizou os componentes, quantidades, datas, justificativa e observações conforme solicitado pelo administrador.'
        );

        mysqli_commit($conexao);
        $transacaoIniciada = false;
        $_SESSION['msg_pedidos'] = 'Alterações enviadas com sucesso! Seu pedido voltou para análise do administrador.';
        header('Location: pedidos_adm.php?pagina=' . $paginaRetorno);
        exit();

    } catch (Throwable $e) {
        if ($transacaoIniciada) {
            mysqli_rollback($conexao);
        }
        $_SESSION['msg_pedidos'] = $e->getMessage();
        header('Location: pedidos_adm.php?pagina=' . $paginaRetorno);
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

function classeStatusPedido($status) {
    $normalizado = mb_strtolower(trim((string)$status), 'UTF-8');
    if (str_contains($normalizado, 'altera')) return 'alteracao';
    if (str_contains($normalizado, 'aprov')) return 'aprovado';
    if (str_contains($normalizado, 'retir')) return 'retirado';
    if (str_contains($normalizado, 'devolv')) return 'devolvido';
    if (str_contains($normalizado, 'recus')) return 'recusado';
    if (str_contains($normalizado, 'cancel')) return 'cancelado';
    return 'analise';
}

function textoStatusPedido($status) {
    $normalizado = mb_strtolower(trim((string)$status), 'UTF-8');
    if ($normalizado === '') return 'Não informado';
    if (str_contains($normalizado, 'altera')) return 'Pedido em Alteração';
    if (str_contains($normalizado, 'aprov')) return 'Pedido Aprovado';
    if (str_contains($normalizado, 'retir')) return 'Pedido Retirado';
    if (str_contains($normalizado, 'devolv')) return 'Pedido Devolvido';
    if (str_contains($normalizado, 'recus')) return 'Pedido Recusado';
    if (str_contains($normalizado, 'cancel')) return 'Pedido Cancelado';
    if ($normalizado === 'pendente' || str_contains($normalizado, 'análise') || str_contains($normalizado, 'analise')) {
        return 'Pedido em Análise';
    }
    return (string)$status;
}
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
        background: #b7edea;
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

    /* CONTAINER E TÍTULO */
    .container {
        width: 100%;
        padding: 8px 18px 20px 18px;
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
        background: #ffffff;
        border: 2px solid #006d77;
        color: #006d77;
    }

    /* CARD EXPANSÍVEL PADRÃO (MESMO VISUAL DO HISTÓRICO DE PEDIDOS) */
    .pedido {
        width: 92%;
        max-width: 860px;
        background: white;
        border-radius: 12px;
        margin: 16px auto;
        box-shadow: 0 2px 8px rgba(0, 109, 119, 0.08);
        border: 2px solid transparent;
        transition: border-color 0.15s ease;
        padding: 0;
        overflow: hidden;
    }

    .pedido:hover {
        border-color: #00c2c7;
    }

    .pedido.aberto {
        border-color: #006d77;
    }

    .pedido-resumo {
        padding: 18px 20px;
        cursor: pointer;
    }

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

    .topo-badges {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .status-badge {
        display: inline-block;
        font-size: 13px;
        font-weight: 700;
        padding: 5px 12px;
        border-radius: 8px;
    }

    /* CORES PADRONIZADAS DE STATUS (PALETA DRAH) */
    .status-analise   { background: #e3e7fb; color: #23307a; border: 1.5px solid #3f51b5; }
    .status-alteracao { background: #fff3cd; color: #7a4d00; border: 1.5px solid #d48806; }
    .status-aprovado  { background: #daf4e8; color: #14593d; border: 1.5px solid #2a9d6f; }
    .status-recusado  { background: #fde2df; color: #7d1b12; border: 1.5px solid #c93b2b; }
    .status-retirado  { background: #ffe5d9; color: #8f2d0b; border: 1.5px solid #ED5721; }
    .status-devolvido { background: #d6f3f2; color: #00464d; border: 1.5px solid #006d77; }
    .status-cancelado { background: #e4eaed; color: #344750; border: 1.5px solid #607d8b; }

    .badge-comprovante {
        background: #e5fffa;
        color: #006d77;
        border: 1.5px solid #00c2c7;
    }

    .indicador-expansao {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 700;
        color: #006d77;
    }

    .seta-expansao {
        display: inline-block;
        font-size: 16px;
        transition: transform 0.2s ease;
    }

    .pedido.aberto .seta-expansao {
        transform: rotate(180deg);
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

    /* BOTÕES PADRONIZADOS */
    .acoes-card {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-top: 14px;
    }

    .btn,
    .btn-secundario,
    .btn-cancelar-pedido,
    .btn-alterar-pedido,
    .btn-enviar-alteracao,
    .btn-cancelar-edicao,
    .btn-adicionar-componente,
    .btn-remover-componente {
        font-family: inherit;
        font-size: 14px;
        font-weight: 700;
        padding: 8px 20px;
        border-radius: 19px;
        cursor: pointer;
        transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
    }

    .btn {
        background: #00c2c7;
        color: #003F47;
        border: 2px solid #00c2c7;
    }

    .btn:hover {
        background: #006d77;
        color: #e5ffff;
        border-color: #006d77;
    }

    .btn-alterar-pedido {
        background: #e5fffa;
        color: #003F47;
        border: 2px solid #006d77;
    }

    .btn-alterar-pedido:hover,
    .btn-enviar-alteracao:hover {
        background: #006d77;
        color: white;
        border-color: #006d77;
    }

    .btn-enviar-alteracao {
        background: #006d77;
        color: white;
        border: 2px solid #006d77;
    }

    .btn-secundario,
    .btn-cancelar-edicao {
        background: #f2f5f6;
        color: #344750;
        border: 2px solid #c9d5da;
    }

    .btn-secundario:hover,
    .btn-cancelar-edicao:hover {
        background: #e4eaed;
        border-color: #607d8b;
    }

    /* Botão de cancelar harmonizado com a paleta DRAH */
    .btn-cancelar-pedido {
        background: #fde2df;
        color: #8c2419;
        border: 2px solid #e6a8a1;
    }

    .btn-cancelar-pedido:hover {
        background: #c93b2b;
        color: white;
        border-color: #c93b2b;
    }

    /* ÁREA EXPANDIDA (DETALHES DO PEDIDO) */
    .pedido-detalhes {
        display: none;
        background: #f2fbfa;
        border-top: 2px solid #b7edea;
        padding: 18px 20px;
    }

    .pedido.aberto .pedido-detalhes {
        display: block;
    }

    .detalhes-cabecalho {
        font-size: 15px;
        font-weight: 800;
        color: #006d77;
        margin-bottom: 14px;
    }

    .aviso-alteracao {
        background: #fff3cd;
        border: 1.5px solid #d48806;
        border-left: 5px solid #d48806;
        color: #7a4d00;
        padding: 14px 16px;
        border-radius: 10px;
        margin-bottom: 14px;
        font-size: 14px;
        line-height: 1.5;
    }

    .aviso-alteracao strong {
        display: block;
        margin-bottom: 4px;
    }

    .evento-card {
        background: white;
        border: 1px solid #cceeea;
        border-left: 5px solid #006d77;
        border-radius: 10px;
        padding: 16px;
    }

    .evento-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px 18px;
        font-size: 14px;
    }

    .campo-bloco {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .campo-bloco p {
        margin: 0;
        color: #333;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    .evento-textos {
        margin-top: 12px;
        padding-top: 12px;
        border-top: 1px solid #eef8f7;
        display: flex;
        flex-direction: column;
        gap: 10px;
        font-size: 14px;
    }

    .bloco-componentes {
        margin-top: 14px;
        padding: 12px 14px;
        background: #e5fffa;
        border-left: 4px solid #00c2c7;
        border-radius: 10px;
    }

    .bloco-componentes > strong {
        display: block;
        color: #006d77;
        font-size: 14px;
        margin-bottom: 8px;
    }

    .componente-historico {
        background: white;
        padding: 8px 12px;
        border-radius: 8px;
        margin: 6px 0;
        font-size: 14px;
        color: #333;
    }

    /* MODO EDIÇÃO (QUANDO EM ALTERAÇÃO) */
    .form-alteracao-pedido { margin: 0; }
    .campo-edicao { display: none; width: 100%; }
    .form-alteracao-pedido.editando .visualizacao { display: none; }
    .form-alteracao-pedido.editando .campo-edicao { display: block; }

    .campo-edicao input,
    .campo-edicao select,
    .campo-edicao textarea {
        font: inherit;
        width: 100%;
        min-height: 40px;
        padding: 9px 11px;
        border: 1.5px solid #00c2c7;
        border-radius: 8px;
        background: #fff;
        color: #333;
    }

    .campo-edicao input:focus,
    .campo-edicao select:focus,
    .campo-edicao textarea:focus {
        outline: none;
        border-color: #006d77;
    }

    .campo-edicao textarea {
        min-height: 88px;
        resize: vertical;
    }

    .lista-componentes {
        display: flex;
        flex-direction: column;
        gap: 9px;
    }

    .linha-componente {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 95px auto;
        gap: 8px;
        align-items: center;
    }

    .btn-adicionar-componente {
        margin-top: 10px;
        background: white;
        color: #006d77;
        border: 1.5px solid #006d77;
        padding: 7px 14px;
        font-size: 13px;
    }

    .btn-adicionar-componente:hover {
        background: #006d77;
        color: white;
    }

    .btn-remover-componente {
        background: #fde2df;
        color: #8c2419;
        border: 1.5px solid #e6a8a1;
        padding: 7px 12px;
        font-size: 12px;
    }

    .btn-remover-componente:hover {
        background: #c93b2b;
        color: white;
        border-color: #c93b2b;
    }

    .acoes-pedido {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 14px;
        padding-top: 12px;
        border-top: 1px solid #e5f5f4;
    }

    .acoes-edicao {
        display: none;
        gap: 10px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .form-alteracao-pedido.editando .acoes-edicao { display: flex; }
    .form-alteracao-pedido.editando .btn-alterar-pedido { display: none; }

    .ajuda-edicao {
        display: block;
        font-size: 12px;
        color: #555;
        margin-top: 5px;
    }

    .estoque-disponivel {
        grid-column: 1 / -1;
        color: #555;
        font-size: 12px;
        margin-top: -4px;
    }

    .quantidade-total-atualizada {
        font-weight: 700;
        color: #006d77;
        padding: 8px 10px;
        background: #e5fffa;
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
        font-size: 26px;
        margin-bottom: 10px;
    }

    .sem-pedidos p {
        color: #666;
        font-size: 16px;
    }

    /* PAGINAÇÃO */
    .paginacao {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 10px;
        margin: 28px 0 10px 0;
        flex-wrap: wrap;
    }

    .paginacao a,
    .paginacao span.ativa {
        display: flex;
        justify-content: center;
        align-items: center;
        min-width: 40px;
        height: 40px;
        padding: 0 14px;
        border-radius: 10px;
        text-decoration: none;
        font-weight: 700;
        font-size: 14px;
    }

    .paginacao a {
        background: white;
        color: #006d77;
        border: 2px solid #00c2c7;
    }

    .paginacao a:hover {
        background: #00c2c7;
        color: white;
    }

    .paginacao span.ativa {
        background: #006d77;
        color: white;
        border: 2px solid #006d77;
    }

    /* MODAL CANCELAR */
    .modal-cancelar {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 3000;
        background: rgba(0, 63, 71, 0.55);
        justify-content: center;
        align-items: center;
        padding: 16px;
    }

    .modal-cancelar .modal-box {
        background: white;
        padding: 26px;
        border-radius: 14px;
        width: 100%;
        max-width: 450px;
        border-top: 5px solid #006d77;
        box-shadow: 0 10px 28px rgba(0, 0, 0, 0.18);
    }

    .modal-cancelar h3 {
        color: #006d77;
        font-size: 20px;
        margin-bottom: 8px;
    }

    .modal-cancelar p {
        color: #555;
        font-size: 14px;
        margin-bottom: 10px;
    }

    .modal-cancelar textarea {
        width: 100%;
        min-height: 95px;
        padding: 12px;
        border: 2px solid #b7edea;
        border-radius: 10px;
        resize: vertical;
        font-family: inherit;
        font-size: 14px;
        margin: 8px 0 16px 0;
    }

    .modal-cancelar textarea:focus {
        outline: none;
        border-color: #006d77;
    }

    .modal-cancelar .botoes {
        display: flex;
        gap: 10px;
    }

    .modal-cancelar .botoes button {
        flex: 1;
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
        header { padding: 0 16px; }
        .pedido-linha { flex-direction: column; }
        .extra {
            margin-left: 0;
            text-align: left;
            max-width: 100%;
            width: 100%;
            border-top: 1px solid #e5f5f4;
            padding-top: 10px;
        }
        .evento-grid { grid-template-columns: 1fr; }
        .linha-componente { grid-template-columns: 1fr 85px; }
        .linha-componente .btn-remover-componente { grid-column: 1 / -1; }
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
      <a href="perfil_adm.php">Perfil</a>
      <a href="pedidos_adm.php" class="active">Meus Pedidos</a>
      <a href="carrinho_adm.php">Carrinho</a>
      <a href="paineladm.php">Painel ADM</a>
      <a href="logout.php">Logout</a>
    </nav>
  </header>

  <!-- CONTEÚDO PRINCIPAL -->
  <div class="container">
    <h2>Meus Pedidos</h2>

    <?php if (!empty($mensagemCancelamento)): ?>
      <div class="msg"><?= h($mensagemCancelamento) ?></div>
    <?php endif; ?>

    <?php if (!empty($mensagemPagina)): ?>
      <div class="msg"><?= h($mensagemPagina) ?></div>
    <?php endif; ?>

    <?php if (!empty($pedidos)): ?>
      <div class="search-bar">
        <input
          type="text"
          id="pesquisa"
          placeholder="Pesquisar nos meus pedidos..."
          onkeyup="filtrarPedidos()"
        />
      </div>

      <?php foreach ($pedidos as $pedido): ?>
        <?php
          $idPedido = (int)$pedido['IDPEDIDO'];
          $statusAtual = mb_strtolower(trim((string)$pedido['STATUSPEDIDO']), 'UTF-8');
          $podeAlterar = ($statusAtual === 'pedido em alteração');
          $podeCancelarPedido = in_array($statusAtual, ['pendente', 'pedido em análise', 'em análise', 'pedido aprovado'], true);

          $observacoesCompletas = (string)($pedido['OBSERVACOES'] ?? '');
          $marcadorAdmin = '[SOLICITAÇÃO DE ALTERAÇÃO DO ADMINISTRADOR]';
          $posMarcadorAdmin = strpos($observacoesCompletas, $marcadorAdmin);
          $solicitacaoAdmin = ($posMarcadorAdmin !== false)
              ? trim(substr($observacoesCompletas, $posMarcadorAdmin + strlen($marcadorAdmin)))
              : '';
          $observacoesUsuario = ($posMarcadorAdmin !== false)
              ? trim(substr($observacoesCompletas, 0, $posMarcadorAdmin))
              : trim($observacoesCompletas);

          $classeStatus = classeStatusPedido($pedido['STATUSPEDIDO'] ?? '');
          $textoStatus = textoStatusPedido($pedido['STATUSPEDIDO'] ?? '');
          $totalItens = (int)$pedido['TOTAL_ITENS'];
          $temDevolucaoReal = !empty($pedido['DATA_DEVOLUCAO']) && strpos((string)$pedido['DATA_DEVOLUCAO'], '0000-00-00') !== 0;
          $minDevolucaoInicial = dataParaInput($pedido['DATA_RETIRADA'] ?? '') ?: date('Y-m-d');
        ?>
        <div class="pedido pedido-item <?= $podeAlterar ? 'aberto' : '' ?>" id="pedido-<?= $idPedido ?>">
          <div class="pedido-resumo" onclick="alternarPedido(<?= $idPedido ?>)">
            <div class="card-topo">
              <div class="topo-badges">
                <span class="status-badge status-<?= h($classeStatus) ?>">
                  Status: <?= h($textoStatus) ?>
                </span>
                <?php if ($classeStatus === 'devolvido'): ?>
                  <span class="status-badge badge-comprovante">Comprovante</span>
                <?php endif; ?>
              </div>
              <span class="indicador-expansao">
                <?= $totalItens ?> <?= $totalItens === 1 ? 'item' : 'itens' ?>
                <span class="seta-expansao">▾</span>
              </span>
            </div>

            <div class="pedido-linha">
              <div class="info">
                <span class="nome">Pedido #<?= sprintf('%04d', $idPedido) ?></span>
                <span class="contato">Solicitado em: <?= formatarDataBR($pedido['DATA_PEDIDO'] ?? null) ?></span>
                <?php if ($podeAlterar): ?>
                  <span class="contato" style="color: #7a4d00; font-weight: 600;">Alteração solicitada pelo administrador</span>
                <?php endif; ?>

                <div class="acoes-card">
                  <button
                    type="button"
                    class="btn btn-toggle-detalhes"
                    onclick="event.stopPropagation(); alternarPedido(<?= $idPedido ?>)">
                    <?= $podeAlterar ? 'Ocultar detalhes' : 'Ver detalhes' ?>
                  </button>

                  <?php if ($podeCancelarPedido): ?>
                    <button
                      type="button"
                      class="btn-cancelar-pedido"
                      onclick="event.stopPropagation(); abrirCancelar(<?= $idPedido ?>)">
                      Cancelar pedido
                    </button>
                  <?php endif; ?>
                </div>
              </div>

              <div class="extra">
                <p>
                  <span class="label">Componentes:</span>
                  <?= h($pedido['COMPONENTES_LISTA'] ?: 'Nenhum componente') ?>
                </p>
                <p>
                  <span class="label">Retirada:</span>
                  <?= formatarDataBR($pedido['DATA_RETIRADA'] ?? null) ?>
                </p>
                <p>
                  <span class="label"><?= $temDevolucaoReal ? 'Devolução real:' : 'Devolução prevista:' ?></span>
                  <?= $temDevolucaoReal ? formatarDataBR($pedido['DATA_DEVOLUCAO']) : formatarDataBR($pedido['DATA_PREVIADEV'] ?? null) ?>
                </p>
              </div>
            </div>
          </div>

          <div class="pedido-detalhes">
            <div class="detalhes-cabecalho">
              Detalhes completos — Pedido #<?= sprintf('%04d', $idPedido) ?>
            </div>

            <?php if ($podeAlterar): ?>
              <div class="aviso-alteracao">
                <strong>O administrador solicitou uma alteração neste pedido:</strong>
                <?= $solicitacaoAdmin !== '' ? nl2br(h($solicitacaoAdmin)) : 'Revise os dados do pedido e envie as alterações solicitadas.' ?>
              </div>
            <?php endif; ?>

            <form method="POST" class="form-alteracao-pedido">
              <input type="hidden" name="acao" value="enviar_alteracao">
              <input type="hidden" name="idpedido" value="<?= $idPedido ?>">
              <input type="hidden" name="pagina" value="<?= (int)$pagina ?>">

              <div class="evento-card">
                <div class="evento-grid">
                  <div class="campo-bloco">
                    <span class="label">Data do pedido:</span>
                    <p><?= formatarDataBR($pedido['DATA_PEDIDO'] ?? null) ?></p>
                  </div>

                  <div class="campo-bloco">
                    <span class="label">Quantidade total:</span>
                    <p class="visualizacao"><?= $totalItens ?> <?= $totalItens === 1 ? 'item' : 'itens' ?></p>
                    <?php if ($podeAlterar): ?>
                      <div class="campo-edicao quantidade-total-atualizada" aria-live="polite">
                        Quantidade total na edição: <?= $totalItens ?> <?= $totalItens === 1 ? 'item' : 'itens' ?>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="campo-bloco">
                    <span class="label">Data de retirada:</span>
                    <p class="visualizacao"><?= formatarDataBR($pedido['DATA_RETIRADA'] ?? null) ?></p>
                    <?php if ($podeAlterar): ?>
                      <div class="campo-edicao">
                        <input type="date" name="data_retirada" value="<?= h(dataParaInput($pedido['DATA_RETIRADA'] ?? '')) ?>" min="<?= date('Y-m-d') ?>" required>
                        <small class="ajuda-edicao">A data de retirada deve ser hoje ou uma data futura.</small>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="campo-bloco">
                    <span class="label">Data de devolução:</span>
                    <p class="visualizacao">
                      <?php
                        if ($temDevolucaoReal) {
                            echo formatarDataBR($pedido['DATA_DEVOLUCAO']) . ' (Real)';
                        } else {
                            echo formatarDataBR($pedido['DATA_PREVIADEV'] ?? null) . ' (Prevista)';
                        }
                      ?>
                    </p>
                    <?php if ($podeAlterar): ?>
                      <div class="campo-edicao">
                        <input type="date" name="data_prevista" value="<?= h(dataParaInput($pedido['DATA_PREVIADEV'] ?? '')) ?>" min="<?= h($minDevolucaoInicial) ?>" required>
                        <small class="ajuda-edicao">A devolução pode ser no mesmo dia da retirada ou em uma data posterior.</small>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="campo-bloco">
                    <span class="label">Estado do componente devolvido:</span>
                    <p><?= h($pedido['ESTADO_COMPONENTE'] ?? $pedido['ESTADO_DEV'] ?? '—') ?></p>
                  </div>
                </div>

                <div class="evento-textos">
                  <div class="campo-bloco">
                    <span class="label">Justificativa:</span>
                    <p class="visualizacao"><?= trim((string)($pedido['JUSTIFICATIVA'] ?? '')) !== '' ? nl2br(h($pedido['JUSTIFICATIVA'])) : '—' ?></p>
                    <?php if ($podeAlterar): ?>
                      <div class="campo-edicao">
                        <textarea name="justificativa" required><?= h($pedido['JUSTIFICATIVA'] ?? '') ?></textarea>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="campo-bloco">
                    <span class="label">Observações:</span>
                    <p class="visualizacao"><?= $observacoesUsuario !== '' ? nl2br(h($observacoesUsuario)) : 'Nenhuma observação registrada.' ?></p>
                    <?php if ($podeAlterar): ?>
                      <div class="campo-edicao">
                        <textarea name="observacoes" placeholder="Acrescente ou atualize suas observações..."><?= h($observacoesUsuario) ?></textarea>
                        <small class="ajuda-edicao">A solicitação escrita pelo administrador será mantida no pedido.</small>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="bloco-componentes">
                  <strong>Componentes e quantidades:</strong>

                  <div class="visualizacao">
                    <?php if (!empty($pedido['ITENS'])): ?>
                      <?php foreach ($pedido['ITENS'] as $item): ?>
                        <p class="componente-historico">
                          <?= h($item['NOME']) ?> — Quantidade: <?= (int)$item['QUANTIDADE'] ?>
                        </p>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <p class="componente-historico">Nenhum componente registrado neste pedido.</p>
                    <?php endif; ?>
                  </div>

                  <?php if ($podeAlterar): ?>
                    <div class="campo-edicao">
                      <div class="lista-componentes">
                        <?php foreach ($pedido['ITENS'] as $item): ?>
                          <div class="linha-componente">
                            <select name="idcomp[]" required>
                              <option value="">Selecione um componente</option>
                              <?php foreach ($componentesCatalogo as $opcao): ?>
                                <option value="<?= (int)$opcao['IDCOMP'] ?>" data-estoque="<?= (int)$opcao['QUANTIDADE'] ?>" <?= (int)$opcao['IDCOMP'] === (int)$item['IDCOMP'] ? 'selected' : '' ?>><?= h($opcao['NOME']) ?></option>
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

                <?php if ($podeAlterar): ?>
                  <div class="acoes-pedido">
                    <button type="button" class="btn-alterar-pedido" onclick="ativarEdicao(this)">Alterar pedido</button>
                    <div class="acoes-edicao">
                      <button type="submit" class="btn-enviar-alteracao" onclick="return confirm('Enviar as alterações para o administrador analisar?')">Enviar para análise</button>
                      <button type="button" class="btn-cancelar-edicao" onclick="cancelarEdicao(this)">Cancelar edição</button>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </form>
          </div>
        </div>
      <?php endforeach; ?>

      <?php if ($totalPaginas > 1): ?>
        <div class="paginacao">
          <?php if ($pagina > 1): ?>
            <a href="?pagina=<?= $pagina - 1 ?>">&laquo; Anterior</a>
          <?php endif; ?>

          <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
            <?php if ($i == $pagina): ?>
              <span class="ativa"><?= $i ?></span>
            <?php else: ?>
              <a href="?pagina=<?= $i ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php endfor; ?>

          <?php if ($pagina < $totalPaginas): ?>
            <a href="?pagina=<?= $pagina + 1 ?>">Próxima &raquo;</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    <?php else: ?>
      <div class="sem-pedidos">
        <h3>Nenhum pedido encontrado</h3>
        <p>Você ainda não realizou nenhum pedido ou reserva.</p>
      </div>
    <?php endif; ?>
  </div>

  <!-- MODELO PARA ADICIONAR COMPONENTES DURANTE A EDIÇÃO -->
  <template id="templateComponente">
    <div class="linha-componente">
      <select name="idcomp[]" required>
        <option value="">Selecione um componente</option>
        <?php foreach ($componentesCatalogo as $opcao): ?>
          <option value="<?= (int)$opcao['IDCOMP'] ?>" data-estoque="<?= (int)$opcao['QUANTIDADE'] ?>"><?= h($opcao['NOME']) ?></option>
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
          <button type="button" class="btn-secundario" onclick="fecharCancelar()">Voltar</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function alternarPedido(id) {
        const card = document.getElementById("pedido-" + id);
        if (!card) return;
        const aberto = card.classList.toggle("aberto");
        const botao = card.querySelector(".btn-toggle-detalhes");
        if (botao) {
            botao.textContent = aberto ? "Ocultar detalhes" : "Ver detalhes";
        }
    }

    function filtrarPedidos() {
        const input = document.getElementById("pesquisa").value.toLowerCase();
        document.querySelectorAll(".pedido-item").forEach(pedido => {
            pedido.style.display = pedido.textContent.toLowerCase().includes(input) ? "block" : "none";
        });
    }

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
            devolucao.min = retirada.value;
            if (devolucao.value && devolucao.value < retirada.value) {
                devolucao.value = retirada.value;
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
        if (campoRetirada) {
            campoRetirada.addEventListener('change', () => atualizarMinimoDevolucao(formulario));
        }

        formulario.addEventListener('submit', function (evento) {
            const campoRet = this.querySelector('input[name="data_retirada"]');
            const campoDev = this.querySelector('input[name="data_prevista"]');
            if (!campoRet || !campoDev) return;

            const retirada = campoRet.value;
            const devolucao = campoDev.value;
            if (!retirada || retirada < '<?= date('Y-m-d') ?>') {
                evento.preventDefault();
                alert('A data de retirada não pode ser anterior a hoje.');
                return;
            }
            if (!devolucao || devolucao < retirada) {
                evento.preventDefault();
                alert('A data prevista de devolução não pode ser anterior à data de retirada.');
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

    document.getElementById("modalCancelar").addEventListener("click", function (e) {
        if (e.target === this) fecharCancelar();
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") fecharCancelar();
    });
  </script>

  <footer>
        <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
    </footer>
</body>
</html>