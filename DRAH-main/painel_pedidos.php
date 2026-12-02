<?php
require_once __DIR__ . "/config.php";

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

        /*
         * PEDIDO APROVADO -> CANCELADO (devolve o estoque)
         */
        elseif ($acao == "cancelar" && $statusAtual == "Pedido Aprovado") {

            $motivo = trim($_POST["motivo"] ?? "");

            if ($motivo !== "") {

                mysqli_begin_transaction($conexao);

                try {

                    // 1) Cancela só se AINDA estiver aprovado (evita devolver estoque 2x)
                    $stmt = mysqli_prepare($conexao, "
                        UPDATE PEDIDO
                        SET STATUSPEDIDO = 'CANCELADO',
                            MOTIVO_CANCELAMENTO = ?,
                            DATA_CANCELAMENTO = NOW()
                        WHERE IDPEDIDO = ?
                          AND STATUSPEDIDO = 'Pedido Aprovado'
                    ");
                    mysqli_stmt_bind_param($stmt, "si", $motivo, $idPedido);
                    mysqli_stmt_execute($stmt);

                    if (mysqli_stmt_affected_rows($stmt) !== 1) {
                        throw new Exception("Pedido já foi alterado.");
                    }
                    mysqli_stmt_close($stmt);

                    // 2) Devolve os componentes ao estoque
                    $stmt = mysqli_prepare($conexao, "
                        UPDATE COMPONENTE c
                        INNER JOIN PEDIDO_COMP pc ON pc.IDCOMP = c.IDCOMP
                        SET c.QUANTIDADE = c.QUANTIDADE + pc.QUANTIDADE
                        WHERE pc.IDPEDIDO = ?
                    ");
                    mysqli_stmt_bind_param($stmt, "i", $idPedido);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);

                    // 3) Registra a ENTRADA no histórico de componentes
                    $stmt = mysqli_prepare($conexao, "
                        INSERT INTO HISTORICO_COMPONENTE (IDCOMP, TIPO, QUANTIDADE, JUSTIFICATIVA)
                        SELECT pc.IDCOMP, 'ENTRADA', pc.QUANTIDADE,
                               CONCAT('Entrada referente ao cancelamento do pedido #', pc.IDPEDIDO)
                        FROM PEDIDO_COMP pc
                        WHERE pc.IDPEDIDO = ?
                    ");
                    mysqli_stmt_bind_param($stmt, "i", $idPedido);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);

                    mysqli_commit($conexao);

                } catch (Throwable $e) {
                    mysqli_rollback($conexao);
                }
            }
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

    .subnav a:hover {
        background: #006d77;
        color: white;
    }

    /* CONTAINER PRINCIPAL */
    .container {
        width: 100%;
        background: LightCyan;
        padding: 26px 18px;
        flex: 1;
    }

    h2 {
        text-align: center;
        color: #006d77;
        font-size: 24px;
        margin-bottom: 22px;
        font-weight: 700;
    }

    /* CARDS */
    .pedido-card {
        width: 90%;
        max-width: 700px;
        background: MintCream;
        border-left: 6px solid #006d77;
        border-radius: 14px;
        padding: 18px;
        margin: 22px auto;
    }

    /* STATUS */
    .status {
        font-size: 15px;
        font-weight: 800;
        padding: 6px 12px;
        border-radius: 8px;
        text-align: center;
        margin-bottom: 14px;
    }

    .aproveitado {
        background: #a8e6e9;
        color: #03484d;
    }

    .pendente {
        background: #ffddc1;
        color: #6b2f00;
    }

    .proximo {
        background: #fff3e6;
        color: #b35a00;
    }

    .label {
        font-weight: 700;
        color: #006d77;
    }

    p {
        font-size: 15px;
        color: #333;
        margin: 6px 0;
    }

    /* RODAPÉ */
    footer {
        bottom: 15px;
        font-size: 12px;
        color: #999;
        text-align: center;
        margin-top: 25px;
    }
    /* CANCELAR PEDIDO */
    .btn-cancelar-pedido {
        background: #fff;
        color: #b3261e;
        font-weight: 700;
        padding: 9px 18px;
        border-radius: 20px;
        border: 2px solid #b3261e;
        cursor: pointer;
        margin-top: 15px;
    }
    .btn-cancelar-pedido:hover { background: #b3261e; color: white; }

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
        min-height: 100px;
        padding: 12px;
        border: 2px solid #b7edea;
        border-radius: 10px;
        resize: vertical;
        font-family: inherit;
        margin: 10px 0;
    }
    .modal-cancelar .botoes { display: flex; gap: 10px; }
    .modal-cancelar .botoes button { flex: 1; margin-top: 0; }
    .btn-voltar-modal {
        background: #fff;
        color: #333;
        font-weight: 700;
        padding: 9px 18px;
        border-radius: 20px;
        border: 2px solid #999;
        cursor: pointer;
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
    <a href="painel_devolverpedidos.php">Devolver Pedidos</a>
</div>

<!-- CONTEÚDO -->
<div class="container">
   <h2> Pedidos em andamento</h2>

<?php
while($pedido = mysqli_fetch_assoc($result)){

    $statusClass = "pendente";
    $statusTexto = "⏳ A preparar para retirada";

    // verifica se já retirou e está aguardando devolução
    if($pedido['STATUSPEDIDO'] == 'RETIRADO'){
        $statusClass = "proximo";
        $statusTexto = "Aguardando devolução";
    }
?>

<div class="pedido-card">

    <div class="status <?php echo $statusClass; ?>">
        <?php echo $statusTexto; ?>
    </div>

    <p>
        <span class="label">Código do Pedido:</span>
        #<?php echo $pedido['IDPEDIDO']; ?>
    </p>

    <p>
        <span class="label">Usuário:</span>
        <?php echo $pedido['NOME']; ?>
    </p>

    <p>
        <span class="label">Contato:</span>
        <?php echo $pedido['EMAIL']; ?>
        |
        <?php echo $pedido['TELEFONE']; ?>
    </p>

    <p>
        <span class="label">Retirada:</span>
        <?php echo date('d/m/Y', strtotime($pedido['DATA_RETIRADA'])); ?>
    </p>

    <p>
        <span class="label">Devolução prevista:</span>
        <?php echo date('d/m/Y', strtotime($pedido['DATA_PREVIADEV'])); ?>
    </p>

    <p>
        <span class="label">Componentes:</span>
        <?php echo $pedido['COMPONENTES']; ?>
    </p>

    <p>
        <span class="label">Quantidade:</span>
        <?php echo $pedido['QUANTIDADES']; ?>
    </p>

    <p>
        <span class="label">Justificativa:</span>
        <?php echo $pedido['JUSTIFICATIVA']; ?>
    </p>

    <p>
        <span class="label">Observações:</span>
        <?php echo $pedido['OBSERVACOES']; ?>
    </p>

    <?php if($pedido['STATUSPEDIDO'] == 'Pedido Aprovado'){ ?>

    <form method="POST" style="margin-top: 15px;">
        <input 
            type="hidden" 
            name="idpedido" 
            value="<?php echo $pedido['IDPEDIDO']; ?>"
        >

        <input 
            type="hidden" 
            name="acao" 
            value="retirar"
        >

        <button type="submit" class="btn-acao">
            Marcar como retirado
        </button>
    </form>

    <button type="button" class="btn-cancelar-pedido"
            onclick="abrirCancelar(<?php echo (int)$pedido['IDPEDIDO']; ?>)">
        Cancelar pedido
    </button>

<?php } ?>


<?php if($pedido['STATUSPEDIDO'] == 'RETIRADO'){ ?>

    <form method="POST" style="margin-top: 15px;">
        <input 
            type="hidden" 
            name="idpedido" 
            value="<?php echo $pedido['IDPEDIDO']; ?>"
        >

        <input 
            type="hidden" 
            name="acao" 
            value="devolver"
        >

        <button type="submit" class="btn-acao">
             Marcar como devolvido
        </button>
    </form>

<?php } ?>

</div>

<?php } ?>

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
</script>

<footer>Copyright © 2026 - 2MB | DRAH - Devolução e Reserva de Aparelhos de Hardware</footer>
</body>
</html>
