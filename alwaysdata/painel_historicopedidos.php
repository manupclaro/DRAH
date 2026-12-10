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

// Inclui no histórico pedidos antigos ou novos que ainda não tenham nenhum registro.
// Para pedidos antigos, este é apenas o estado atual disponível, não uma recuperação
// das etapas anteriores que nunca foram gravadas.
$pedidosSemHistorico = mysqli_query(
    $conexao,
    "SELECT p.IDPEDIDO
     FROM PEDIDO p
     LEFT JOIN HISTORICO_PEDIDO h ON h.IDPEDIDO = p.IDPEDIDO
     WHERE h.IDPEDIDO IS NULL
     ORDER BY p.IDPEDIDO"
);

if ($pedidosSemHistorico) {
    while ($pedidoSemHistorico = mysqli_fetch_assoc($pedidosSemHistorico)) {
        $idPedidoSemHistorico = (int)$pedidoSemHistorico['IDPEDIDO'];
        registrarHistoricoPedido(
            $conexao,
            $idPedidoSemHistorico,
            'Registro inicial',
            'Sistema',
            'Primeiro estado disponível copiado para a linha do tempo. Ações anteriores à ativação do histórico não podem ser recuperadas automaticamente.'
        );
    }
}

if (!function_exists('h')) {
    function h($valor) {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('dataHistoricoBR')) {
    function dataHistoricoBR($data, $comHora = false) {
        if (empty($data) || strpos((string)$data, '0000-00-00') === 0) {
            return '—';
        }
        $timestamp = strtotime((string)$data);
        return $timestamp ? date($comHora ? 'd/m/Y H:i' : 'd/m/Y', $timestamp) : '—';
    }
}

$sql = "
    SELECT h.*
    FROM HISTORICO_PEDIDO h
    INNER JOIN (
        SELECT IDPEDIDO, MAX(DATA_REGISTRO) AS ULTIMA_ACAO
        FROM HISTORICO_PEDIDO
        GROUP BY IDPEDIDO
    ) ult ON ult.IDPEDIDO = h.IDPEDIDO
    ORDER BY ult.ULTIMA_ACAO DESC, h.IDPEDIDO DESC,
             h.DATA_REGISTRO ASC, h.IDHISTORICO ASC
";

$result = mysqli_query($conexao, $sql);
if (!$result) {
    die("Não foi possível carregar o histórico dos pedidos. Verifique se a tabela HISTORICO_PEDIDO foi criada.");
}

$historicos = [];
while ($linha = mysqli_fetch_assoc($result)) {
    $id = (int)$linha['IDPEDIDO'];
    $historicos[$id][] = $linha;
}

function classeStatusHistorico($status) {
    $normalizado = mb_strtolower(trim((string)$status), 'UTF-8');
    if (str_contains($normalizado, 'altera')) return 'alteracao';
    if (str_contains($normalizado, 'aprov')) return 'aprovado';
    if (str_contains($normalizado, 'retir')) return 'retirado';
    if (str_contains($normalizado, 'devolv')) return 'devolvido';
    if (str_contains($normalizado, 'recus')) return 'recusado';
    if (str_contains($normalizado, 'cancel')) return 'cancelado';
    return 'analise';
}

function textoStatusHistorico($status) {
    $normalizado = mb_strtolower(trim((string)$status), 'UTF-8');
    if ($normalizado === '' ) return 'Não informado';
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
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Histórico de Pedidos | DRAH</title>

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

    /* CARD CLICÁVEL E EXPANSÍVEL DO HISTÓRICO */
    .pedido-historico {
        padding: 0;
        overflow: hidden;
    }

    .pedido-historico:hover {
        border-color: #00c2c7;
    }

    .pedido-historico.aberto {
        border-color: #006d77;
    }

    .pedido-resumo {
        padding: 18px 20px;
        cursor: pointer;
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

    .pedido-historico.aberto .seta-expansao {
        transform: rotate(180deg);
    }

    /* ÁREA EXPANDIDA COM TODOS OS REGISTROS DO PEDIDO */
    .pedido-detalhes {
        display: none;
        background: #f2fbfa;
        border-top: 2px solid #b7edea;
        padding: 18px 20px;
    }

    .pedido-historico.aberto .pedido-detalhes {
        display: block;
    }

    .detalhes-cabecalho {
        font-size: 15px;
        font-weight: 800;
        color: #006d77;
        margin-bottom: 14px;
    }

    .evento-card {
        background: white;
        border: 1px solid #cceeea;
        border-left: 5px solid #006d77;
        border-radius: 10px;
        padding: 16px;
        margin-bottom: 14px;
    }

    .evento-card:last-child {
        margin-bottom: 0;
    }

    .evento-topo {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 10px;
        padding-bottom: 10px;
        border-bottom: 1px solid #e5f5f4;
    }

    .evento-titulo {
        color: #006d77;
        font-size: 16px;
        font-weight: 800;
        margin-bottom: 10px;
    }

    .evento-data {
        font-size: 13px;
        color: #666;
        font-weight: 600;
    }

    .evento-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px 18px;
        font-size: 14px;
    }

    .evento-grid p {
        margin: 2px 0;
        color: #333;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    .evento-textos {
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid #eef8f7;
        font-size: 14px;
    }

    .evento-textos p {
        margin: 4px 0;
        color: #333;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    .bloco-componentes {
        margin-top: 12px;
        padding: 12px 14px;
        background: #e5fffa;
        border-left: 4px solid #00c2c7;
        border-radius: 10px;
    }

    .bloco-componentes strong {
        display: block;
        color: #006d77;
        font-size: 14px;
        margin-bottom: 8px;
    }

    .componente-historico {
        background: white;
        padding: 7px 10px;
        border-radius: 8px;
        margin: 6px 0;
        font-size: 14px;
        color: #333;
    }

    .descricao-evento {
        margin-top: 12px;
        padding: 12px 14px;
        background: #f2fbfa;
        border-left: 4px solid #006d77;
        border-radius: 10px;
        font-size: 14px;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    @media (max-width: 680px) {
        .evento-grid {
            grid-template-columns: 1fr;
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
        <a href="painel_avaliarpedidos.php">Avaliação</a>
        <a href="painel_historicopedidos.php" class="active">Histórico</a>
        <a href="painel_devolverpedidos.php">Devolução</a>
        <a href="paineladm.php">Painel ADM</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<!-- SUB NAV -->
<div class="subnav">
    <a href="painel_avaliarpedidos.php">Avaliar Pedidos</a>
    <a href="painel_historicopedidos.php" class="active">Histórico de Pedidos</a>
    <a href="painel_devolverpedidos.php">Devolver Pedidos</a>
</div>

<div class="container">
    <h2>Histórico Completo de Pedidos</h2>

    <div class="search-bar">
        <input
            type="text"
            id="pesquisa"
            placeholder="Pesquisar pedidos..."
            onkeyup="filtrarPedidos()"
        />
    </div>

    <?php if (!empty($historicos)): ?>
        <?php foreach ($historicos as $idPedido => $registros):
            $ultimoRegistro = end($registros);
            $dadosResumo = json_decode($ultimoRegistro['DADOS_JSON'] ?? '', true);
            if (!is_array($dadosResumo)) $dadosResumo = [];
            $usuarioResumo = $dadosResumo['usuario'] ?? [];
            $datasResumo = $dadosResumo['datas'] ?? [];
            $componentesResumo = $dadosResumo['componentes'] ?? [];
            if (!is_array($componentesResumo)) $componentesResumo = [];

            $nomesComponentes = [];
            foreach ($componentesResumo as $compResumo) {
                $nomeComp = trim((string)($compResumo['nome'] ?? ''));
                if ($nomeComp !== '') {
                    $nomesComponentes[] = $nomeComp;
                }
            }
            $textoComponentesResumo = !empty($nomesComponentes) ? implode(', ', $nomesComponentes) : '—';

            $classeAtual = classeStatusHistorico($ultimoRegistro['STATUSPEDIDO'] ?? '');
            $statusAtualTexto = textoStatusHistorico($ultimoRegistro['STATUSPEDIDO'] ?? '');
            $totalEventos = count($registros);
        ?>
            <div class="pedido pedido-historico pedido-item" id="historico-<?= (int)$idPedido ?>">
                <div class="pedido-resumo" onclick="alternarHistorico(<?= (int)$idPedido ?>)">
                    <div class="card-topo">
                        <span class="status-badge status-<?= h($classeAtual) ?>">
                            Status: <?= h($statusAtualTexto) ?>
                        </span>
                        <span class="indicador-expansao">
                            <?= $totalEventos ?> <?= $totalEventos === 1 ? 'registro' : 'registros' ?>
                            <span class="seta-expansao">▾</span>
                        </span>
                    </div>

                    <div class="pedido-linha">
                        <div class="info">
                            <span class="nome"><?= h($usuarioResumo['nome'] ?? 'Não informado') ?></span>
                            <span class="contato">📧 <?= h($usuarioResumo['email'] ?? 'Não informado') ?></span>
                            <span class="contato">📱 <?= h($usuarioResumo['telefone'] ?? 'Não informado') ?></span>

                            <div class="acoes-card">
                                <button
                                    type="button"
                                    class="btn btn-toggle-detalhes"
                                    onclick="event.stopPropagation(); alternarHistorico(<?= (int)$idPedido ?>)">
                                    Ver detalhes
                                </button>
                            </div>
                        </div>

                        <div class="extra">
                            <p>
                                <span class="label">Pedido:</span>
                                #<?= (int)$idPedido ?>
                            </p>
                            <p>
                                <span class="label">Componentes:</span>
                                <?= h($textoComponentesResumo) ?>
                            </p>
                            <p>
                                <span class="label">Retirada:</span>
                                <?= dataHistoricoBR($datasResumo['retirada'] ?? null) ?>
                            </p>
                            <p>
                                <span class="label">Última atualização:</span>
                                <?= dataHistoricoBR($ultimoRegistro['DATA_REGISTRO'] ?? null, true) ?>
                            </p>
                        </div>
                    </div>
                </div>

                <div class="pedido-detalhes">
                    <div class="detalhes-cabecalho">
                        Linha do tempo completa — Pedido #<?= (int)$idPedido ?>
                    </div>

                    <?php foreach ($registros as $registro):
                        $dados = json_decode($registro['DADOS_JSON'] ?? '', true);
                        if (!is_array($dados)) $dados = [];
                        $usuario = $dados['usuario'] ?? [];
                        $datas = $dados['datas'] ?? [];
                        $componentes = $dados['componentes'] ?? [];
                        if (!is_array($componentes)) $componentes = [];
                        $classe = classeStatusHistorico($registro['STATUSPEDIDO'] ?? '');
                        $statusExibicao = textoStatusHistorico($registro['STATUSPEDIDO'] ?? '');
                    ?>
                        <div class="evento-card">
                            <div class="evento-topo">
                                <span class="status-badge status-<?= h($classe) ?>">
                                    Status: <?= h($statusExibicao) ?>
                                </span>
                                <span class="evento-data">
                                    <?= dataHistoricoBR($registro['DATA_REGISTRO'] ?? null, true) ?>
                                </span>
                            </div>

                            <div class="evento-titulo">
                                <?= h($registro['EVENTO'] ?? 'Atualização do pedido') ?>
                            </div>

                            <div class="evento-grid">
                                <p>
                                    <span class="label">Usuário:</span>
                                    <?= h($usuario['nome'] ?? 'Não informado') ?>
                                </p>
                                <p>
                                    <span class="label">Data do pedido:</span>
                                    <?= dataHistoricoBR($datas['pedido'] ?? null) ?>
                                </p>
                                <p>
                                    <span class="label">Email:</span>
                                    <?= h($usuario['email'] ?? 'Não informado') ?>
                                </p>
                                <p>
                                    <span class="label">Data de retirada:</span>
                                    <?= dataHistoricoBR($datas['retirada'] ?? null) ?>
                                </p>
                                <p>
                                    <span class="label">Telefone:</span>
                                    <?= h($usuario['telefone'] ?? 'Não informado') ?>
                                </p>
                                <p>
                                    <span class="label">Devolução prevista:</span>
                                    <?= dataHistoricoBR($datas['devolucao_prevista'] ?? null) ?>
                                </p>
                                <p>
                                    <span class="label">Data e hora do registro:</span>
                                    <?= dataHistoricoBR($registro['DATA_REGISTRO'] ?? null, true) ?>
                                </p>
                                <p>
                                    <span class="label">Devolução real:</span>
                                    <?= dataHistoricoBR($datas['devolucao_real'] ?? null) ?>
                                </p>
                            </div>

                            <div class="evento-textos">
                                <p>
                                    <span class="label">Justificativa:</span>
                                    <?= nl2br(h($dados['justificativa'] ?? '—')) ?>
                                </p>
                                <p>
                                    <span class="label">Observações do pedido:</span>
                                    <?= nl2br(h($dados['observacoes'] ?? '—')) ?>
                                </p>
                            </div>

                            <div class="bloco-componentes">
                                <strong>Componentes e quantidades:</strong>
                                <?php if (!empty($componentes)): ?>
                                    <?php foreach ($componentes as $componente): ?>
                                        <p class="componente-historico">
                                            <?= h($componente['nome'] ?? 'Componente') ?> —
                                            Quantidade: <?= (int)($componente['quantidade'] ?? 0) ?>
                                        </p>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="componente-historico">Nenhum componente registrado neste momento.</p>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($registro['DESCRICAO'])): ?>
                                <div class="descricao-evento">
                                    <span class="label">Detalhes desta ação:</span><br>
                                    <?= nl2br(h($registro['DESCRICAO'])) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="sem-pedidos">
            <h3>Nenhum histórico encontrado</h3>
            <p>Ainda não existem registros de pedidos. Depois de configurar a tabela, execute a migração inicial.</p>
        </div>
    <?php endif; ?>
</div>

<script>
function alternarHistorico(id) {
    const card = document.getElementById("historico-" + id);
    if (!card) return;
    const aberto = card.classList.toggle("aberto");
    const botao = card.querySelector(".btn-toggle-detalhes");
    if (botao) {
        botao.textContent = aberto ? "Ocultar detalhes" : "Ver detalhes";
    }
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
        const nome = pedido.querySelector(".pedido-resumo .nome");
        const status = pedido.querySelector(".pedido-resumo .status-badge");
        const texto = (nome ? nome.textContent : "") + " " +
                      (status ? status.textContent.replace(/^\s*Status:\s*/i, "") : "");
        pedido.style.display = combina(texto, digitado) ? "block" : "none";
    });
}
</script>

<footer>
    <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
</footer>
</body>
</html>