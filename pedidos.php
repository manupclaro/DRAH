<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Suporte para diferentes nomes de variáveis de sessão
$id_usuario_logado = $_SESSION['id_user'] ?? $_SESSION['iduser'] ?? $_SESSION['usuario_id'] ?? null;

// Verifica se o usuário está logado
if (!$id_usuario_logado) {
    header("Location: login.php");
    exit();
}

// Configuração de Conexão com o Banco de Dados
$host     = 'localhost';
$dbname   = 'DRAH';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// ─── CANCELAR PEDIDO (pelo próprio usuário) ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'cancelar') {

    $idPedidoCancelar = (int)($_POST['idpedido'] ?? 0);
    $motivoUsuario    = trim($_POST['motivo'] ?? '');
    $motivoFinal      = ($motivoUsuario === '')
        ? 'Cancelado pelo usuário.'
        : mb_substr('Cancelado pelo usuário: ' . $motivoUsuario, 0, 255);

    try {
        $pdo->beginTransaction();

        // Trava o pedido e garante que ele é DESTE usuário
        $stmtP = $pdo->prepare("SELECT STATUSPEDIDO FROM PEDIDO
                                WHERE IDPEDIDO = :id AND IDUSER = :user FOR UPDATE");
        $stmtP->execute(['id' => $idPedidoCancelar, 'user' => $id_usuario_logado]);
        $statusAtualPedido = $stmtP->fetchColumn();
        $statusNorm = mb_strtolower((string)$statusAtualPedido);

        $podeCancelar = ['pendente', 'pedido em análise', 'pedido aprovado'];

        if ($statusAtualPedido === false || !in_array($statusNorm, $podeCancelar, true)) {

            $pdo->rollBack();
            $_SESSION['msg_cancelamento'] = "Este pedido não pode mais ser cancelado.";

        } else {

            $stmtU = $pdo->prepare("UPDATE PEDIDO
                                    SET STATUSPEDIDO = 'CANCELADO',
                                        MOTIVO_CANCELAMENTO = :motivo,
                                        DATA_CANCELAMENTO = NOW()
                                    WHERE IDPEDIDO = :id AND IDUSER = :user");
            $stmtU->execute(['motivo' => $motivoFinal, 'id' => $idPedidoCancelar, 'user' => $id_usuario_logado]);

            // Só pedidos APROVADOS já baixaram o estoque -> devolve os itens
            if ($statusNorm === 'pedido aprovado') {

                $stmtE = $pdo->prepare("UPDATE COMPONENTE c
                                        INNER JOIN PEDIDO_COMP pc ON pc.IDCOMP = c.IDCOMP
                                        SET c.QUANTIDADE = c.QUANTIDADE + pc.QUANTIDADE
                                        WHERE pc.IDPEDIDO = :id");
                $stmtE->execute(['id' => $idPedidoCancelar]);

                $stmtH = $pdo->prepare("INSERT INTO HISTORICO_COMPONENTE (IDCOMP, TIPO, QUANTIDADE, JUSTIFICATIVA)
                                        SELECT pc.IDCOMP, 'ENTRADA', pc.QUANTIDADE,
                                               CONCAT('Entrada referente ao cancelamento do pedido #', pc.IDPEDIDO)
                                        FROM PEDIDO_COMP pc
                                        WHERE pc.IDPEDIDO = :id");
                $stmtH->execute(['id' => $idPedidoCancelar]);
            }

            $pdo->commit();
            $_SESSION['msg_cancelamento'] = "Pedido cancelado com sucesso!";
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $_SESSION['msg_cancelamento'] = "Não foi possível cancelar o pedido.";
    }

    header("Location: pedidos.php");
    exit();
}

$mensagemCancelamento = $_SESSION['msg_cancelamento'] ?? '';
unset($_SESSION['msg_cancelamento']);

// ─── PAGINAÇÃO ─────────────────────────────────────────────
$porPagina = 5;
$pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;

// Conta quantos pedidos o usuário possui
$sqlTotal = "SELECT COUNT(*) FROM PEDIDO WHERE IDUSER = :id_user";
$stmtTotal = $pdo->prepare($sqlTotal);
$stmtTotal->execute(['id_user' => $id_usuario_logado]);

$totalRegistros = (int)$stmtTotal->fetchColumn();
$totalPaginas = max(1, ceil($totalRegistros / $porPagina));

// Corrige a página
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $porPagina;

// ─── CONSULTA DOS PEDIDOS ───────────────────────────────────
$sql = "SELECT 
            p.*,
            GROUP_CONCAT(c.NOME SEPARATOR ', ') AS COMPONENTES_LISTA,
            SUM(pc.QUANTIDADE) AS TOTAL_ITENS
        FROM PEDIDO p
        LEFT JOIN PEDIDO_COMP pc ON p.IDPEDIDO = pc.IDPEDIDO
        LEFT JOIN COMPONENTE c ON pc.IDCOMP = c.IDCOMP
        WHERE p.IDUSER = :id_user
        GROUP BY p.IDPEDIDO
        ORDER BY p.DATA_PEDIDO DESC
        LIMIT :limite OFFSET :offset";

$stmt = $pdo->prepare($sql);

$stmt->bindValue(':id_user', $id_usuario_logado, PDO::PARAM_INT);
$stmt->bindValue(':limite', $porPagina, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$pedidos = $stmt->fetchAll();

// Dicionário de cores para as etiquetas de status
$status_classes = [
    'Aprovado'   => 'status-aprov',
    'Devolvido'  => 'status-dev',
    'Retirado'   => 'status-anda',
    'Em Análise' => 'status-ana',
    'Recusado'   => 'status-recus',
    'CANCELADO'  => 'status-canc'
];

// Função auxiliar para formatar datas no padrão DD/MM/AAAA
function formatarDataBR($data) {
    if (empty($data) || $data === '0000-00-00 00:00:00' || $data === '0000-00-00') {
        return '—';
    }
    return date('d/m/Y', strtotime($data));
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

            <?php if (empty($pedidos)): ?>
                <p style="text-align:center; color: #666; padding: 40px 0;">Você ainda não realizou nenhum pedido ou reserva.</p>
            <?php else: ?>
                <?php foreach ($pedidos as $pedido): 
                    $classe_status = $status_classes[$pedido['STATUSPEDIDO']] ?? 'status-ana';
                ?>
            <div class="pedido">
                <div class="pedido-header">
                    <strong>Pedido #<?= sprintf('%04d', $pedido['IDPEDIDO']) ?></strong>

                    <div class="badges">
                        <span class="<?= $classe_status ?>"><?= htmlspecialchars($pedido['STATUSPEDIDO']) ?></span>
                    
                        <?php if ($pedido['STATUSPEDIDO'] === 'Devolvido'): ?>
                            <span class="comprovante">Comprovante</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="grid">
                    <div>
                        <label>Componentes</label>
                        <div class="info"><?= htmlspecialchars($pedido['COMPONENTES_LISTA'] ?? 'Nenhum componente') ?></div>
                    </div>

                    <div>
                        <label>Quantidade total</label>
                        <div class="info"><?= (int)$pedido['TOTAL_ITENS'] ?> <?= (int)$pedido['TOTAL_ITENS'] === 1 ? 'item' : 'itens' ?></div>
                    </div>

                    <div>
                        <label>Data de retirada</label>
                        <div class="info"><?= formatarDataBR($pedido['DATA_RETIRADA'] ?? null) ?></div>
                    </div>

                    <div>
                        <label>Data de devolução</label>
                        <div class="info">
                        <?php 
                            if (!empty($pedido['DATA_DEVOLUCAO']) && $pedido['DATA_DEVOLUCAO'] !== '0000-00-00') {
                                echo formatarDataBR($pedido['DATA_DEVOLUCAO']) . " (Real)";
                            } else {
                                echo formatarDataBR($pedido['DATA_PREVIADEV'] ?? null) . " (Prevista)";
                            }
                        ?>
                        </div>
                    </div>

                    <div>
                        <label>Estado do componente devolvido</label>
                        <div class="info"><?= htmlspecialchars($pedido['ESTADO_COMPONENTE'] ?? $pedido['ESTADO_DEV'] ?? '—') ?></div>
                    </div>

                    <div>
                        <label>Justificativa</label>
                        <div class="info"><?= htmlspecialchars($pedido['JUSTIFICATIVA'] ?? '—') ?></div>
                    </div>

                    <div style="grid-column: span 2;">
                        <label>Observações</label>
                        <div class="info"><?= htmlspecialchars($pedido['OBSERVACOES'] ?? 'Nenhuma observação registrada.') ?></div>
                    </div>
                </div>
                
                <?php if (in_array(mb_strtolower((string)$pedido['STATUSPEDIDO']), ['pendente', 'pedido em análise', 'pedido aprovado'], true)): ?>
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

    <!-- POPUP CANCELAR PEDIDO -->
    <div class="modal-cancelar" id="modalCancelar">
        <div class="modal-box">
            <h3>Cancelar pedido <span id="numPedidoCancelar"></span></h3>
            <p>Tem certeza? Se quiser, conte o motivo (opcional):</p>

            <form method="POST">
                <input type="hidden" name="acao" value="cancelar">
                <input type="hidden" name="idpedido" id="idPedidoCancelar">

                <textarea name="motivo" maxlength="200" placeholder="Ex.: não preciso mais dos componentes..."></textarea>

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