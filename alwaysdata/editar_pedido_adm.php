<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: catalogo.php");
    exit();
}

// Mesmos nomes de sessão aceitos em pedidos.php
$idUsuario = $_SESSION['id_user'] ?? $_SESSION['iduser'] ?? $_SESSION['usuario_id'] ?? null;

if (!$idUsuario) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . "/config.php";

// Escapa o texto antes de mostrar na tela
if (!function_exists('h')) {
    function h($valor) {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

$LISTA = "pedidos_adm.php";

$idPedido = intval($_POST['idpedido'] ?? $_GET['id'] ?? 0);


/*
 * 1) BUSCA O PEDIDO
 *    Só o dono do pedido pode alterá-lo, e só enquanto ele estiver
 *    com o status "Pedido em Alteração".
 */
$stmt = mysqli_prepare(
    $conexao,
    "SELECT IDPEDIDO, STATUSPEDIDO, JUSTIFICATIVA, OBSERVACOES, DATA_RETIRADA, DATA_PREVIADEV
     FROM PEDIDO
     WHERE IDPEDIDO = ? AND IDUSER = ?"
);
mysqli_stmt_bind_param($stmt, "ii", $idPedido, $idUsuario);
mysqli_stmt_execute($stmt);
$pedido = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$pedido || $pedido['STATUSPEDIDO'] !== 'Pedido em Alteração') {
    header("Location: " . $LISTA);
    exit();
}


/*
 * 2) ITENS DO PEDIDO (com o estoque atual de cada componente)
 */
$stmt = mysqli_prepare(
    $conexao,
    "SELECT pc.IDCOMP, pc.QUANTIDADE AS QTD, c.NOME, c.QUANTIDADE AS ESTOQUE
     FROM PEDIDO_COMP pc
     INNER JOIN COMPONENTE c ON c.IDCOMP = pc.IDCOMP
     WHERE pc.IDPEDIDO = ?
     ORDER BY c.NOME"
);
mysqli_stmt_bind_param($stmt, "i", $idPedido);
mysqli_stmt_execute($stmt);
$resItens = mysqli_stmt_get_result($stmt);

$itens = [];
while ($linha = mysqli_fetch_assoc($resItens)) {
    $itens[] = $linha;
}
mysqli_stmt_close($stmt);


/*
 * 3) SALVAR A ALTERAÇÃO
 */
$erros = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $justificativa = trim($_POST['justificativa'] ?? '');
    $dataRetirada  = $_POST['data_retirada'] ?? '';
    $dataDevolucao = $_POST['data_devolucao'] ?? '';
    $qtdPost       = $_POST['qtd'] ?? [];
    $resposta      = trim($_POST['resposta'] ?? '');

    if (!is_array($qtdPost)) {
        $qtdPost = [];
    }

    $dataValida = function ($d) {
        $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
        return $dt && $dt->format('Y-m-d') === $d;
    };

    $hoje = date('Y-m-d');

    if ($justificativa === '') {
        $erros[] = "Informe a justificativa do pedido.";
    }

    if (!$dataValida($dataRetirada)) {
        $erros[] = "Informe uma data de retirada válida.";
    } elseif ($dataRetirada < $hoje) {
        $erros[] = "A data de retirada não pode estar no passado.";
    }

    if (!$dataValida($dataDevolucao)) {
        $erros[] = "Informe uma data de devolução válida.";
    } elseif ($dataValida($dataRetirada) && $dataDevolucao < $dataRetirada) {
        $erros[] = "A data de devolução deve ser igual ou posterior à data de retirada.";
    }

    // Quantidades: 0 retira o componente do pedido
    $novasQuantidades = [];
    $totalItens = 0;

    foreach ($itens as $item) {

        $idComp = (int)$item['IDCOMP'];

        $q = isset($qtdPost[$idComp]) ? intval($qtdPost[$idComp]) : (int)$item['QTD'];

        if ($q < 0) {
            $q = 0;
        }

        if ($q > (int)$item['ESTOQUE']) {
            $erros[] = sprintf(
                '"%s": a quantidade pedida (%d) é maior que o estoque disponível (%d).',
                $item['NOME'],
                $q,
                $item['ESTOQUE']
            );
        }

        $novasQuantidades[$idComp] = $q;
        $totalItens += $q;
    }

    if ($totalItens === 0) {
        $erros[] = "O pedido precisa ter pelo menos um componente.";
    }

    if (empty($erros)) {

        mysqli_begin_transaction($conexao);

        try {

            // Trava o pedido e confere de novo o dono e o status
            $stmt = mysqli_prepare(
                $conexao,
                "SELECT STATUSPEDIDO, OBSERVACOES
                 FROM PEDIDO
                 WHERE IDPEDIDO = ? AND IDUSER = ?
                 FOR UPDATE"
            );
            mysqli_stmt_bind_param($stmt, "ii", $idPedido, $idUsuario);
            mysqli_stmt_execute($stmt);
            $atual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$atual || $atual['STATUSPEDIDO'] !== 'Pedido em Alteração') {
                throw new Exception("Este pedido não está mais aguardando alteração.");
            }

            // Atualiza (ou remove) cada componente
            foreach ($novasQuantidades as $idComp => $q) {

                if ($q === 0) {
                    $stmt = mysqli_prepare(
                        $conexao,
                        "DELETE FROM PEDIDO_COMP WHERE IDPEDIDO = ? AND IDCOMP = ?"
                    );
                    mysqli_stmt_bind_param($stmt, "ii", $idPedido, $idComp);
                } else {
                    $stmt = mysqli_prepare(
                        $conexao,
                        "UPDATE PEDIDO_COMP SET QUANTIDADE = ? WHERE IDPEDIDO = ? AND IDCOMP = ?"
                    );
                    mysqli_stmt_bind_param($stmt, "iii", $q, $idPedido, $idComp);
                }

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Erro ao atualizar os componentes.");
                }
                mysqli_stmt_close($stmt);
            }

            // Mantém a solicitação do administrador e registra a correção
            $registro = "[PEDIDO ALTERADO PELO USUÁRIO EM " . date('d/m/Y') . "]\n"
                      . ($resposta !== ''
                          ? $resposta
                          : "O pedido foi corrigido e reenviado para análise.");

            $obsAntigas = trim((string)$atual['OBSERVACOES']);
            $novaObs = ($obsAntigas !== '')
                ? $atual['OBSERVACOES'] . "\n\n" . $registro
                : $registro;

            // Volta para "Pendente": o pedido reaparece em "Avaliar pedidos"
            $stmt = mysqli_prepare(
                $conexao,
                "UPDATE PEDIDO
                 SET STATUSPEDIDO = 'Pendente',
                     JUSTIFICATIVA = ?,
                     DATA_RETIRADA = ?,
                     DATA_PREVIADEV = ?,
                     OBSERVACOES = ?
                 WHERE IDPEDIDO = ? AND IDUSER = ?"
            );
            mysqli_stmt_bind_param(
                $stmt,
                "ssssii",
                $justificativa,
                $dataRetirada,
                $dataDevolucao,
                $novaObs,
                $idPedido,
                $idUsuario
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Erro ao atualizar o pedido.");
            }
            mysqli_stmt_close($stmt);

            mysqli_commit($conexao);

            header("Location: " . $LISTA . "?sucesso=alterado");
            exit();

        } catch (Exception $e) {

            mysqli_rollback($conexao);

            $erros[] = "Não foi possível salvar a alteração. " . $e->getMessage();
        }
    }
}

// Valores mostrados no formulário (se deu erro, mantém o que foi digitado)
$valorJustificativa = $_POST['justificativa'] ?? ($pedido['JUSTIFICATIVA'] ?? '');
$valorRetirada      = $_POST['data_retirada'] ?? substr((string)$pedido['DATA_RETIRADA'], 0, 10);
$valorDevolucao     = $_POST['data_devolucao'] ?? substr((string)$pedido['DATA_PREVIADEV'], 0, 10);
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Alterar Pedido | DRAH</title>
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
        gap: 18px;
    }

    h1 {
        font-size: 24px;
        text-align: center;
        color: #006d77;
        padding-bottom: 10px;
        border-bottom: 2px solid #b7edea;
    }

    h2 {
        font-size: 18px;
        color: #006d77;
    }

    .solicitacao {
        background: #fff8e1;
        border: 2px solid #f39c12;
        border-radius: 12px;
        padding: 14px 16px;
        font-size: 14px;
        line-height: 1.5;
    }

    .solicitacao strong {
        display: block;
        color: #8a4500;
        margin-bottom: 6px;
    }

    .erros {
        background: mistyrose;
        border: 1px solid red;
        color: red;
        border-radius: 10px;
        padding: 12px 16px;
        font-size: 14px;
    }

    .erros ul {
        margin-left: 18px;
    }

    .dica {
        font-size: 13px;
        color: #666;
        margin-top: -8px;
    }

    .item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #E5FFFA;
        border: 2px solid #b7edea;
        border-radius: 10px;
        padding: 10px 14px;
        margin-bottom: 10px;
    }

    .item-nome {
        font-weight: 700;
        font-size: 15px;
    }

    .item-nome small {
        display: block;
        font-weight: 400;
        color: #666;
        font-size: 12px;
    }

    .item input {
        width: 90px;
    }

    label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        color: #666;
        margin-bottom: 4px;
    }

    input, textarea {
        width: 100%;
        padding: 10px 12px;
        border: 2px solid #b7edea;
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        background: #E5FFFA;
        outline: none;
    }

    input:focus, textarea:focus {
        border-color: #00c2c7;
    }

    .grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
    }

    .acoes {
        display: flex;
        gap: 12px;
        margin-top: 6px;
    }

    .btn-salvar {
        background: #00c2c7;
        color: white;
        border: 2px solid #00c2c7;
        padding: 11px 24px;
        border-radius: 20px;
        font-family: inherit;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
    }

    .btn-salvar:hover {
        background: #006d77;
        border-color: #006d77;
    }

    .cancelar {
        background: #E5FFFA;
        color: #006d77;
        border: 2px solid #b7edea;
        padding: 11px 24px;
        border-radius: 20px;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        display: inline-block;
    }

    .cancelar:hover {
        background: #b7edea;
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

    @media (max-width: 700px) {
        .grid { grid-template-columns: 1fr; }
        .item { flex-direction: column; align-items: flex-start; }
        .item input { width: 100%; }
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

  <div class="wrap">
    <section class="card">

      <h1>Alterar pedido #<?= sprintf('%04d', $idPedido) ?></h1>

      <div class="solicitacao">
        <strong>Observações do pedido (inclui a solicitação do administrador):</strong>
        <?= nl2br(h($pedido['OBSERVACOES'] ?: 'Nenhuma observação registrada.')) ?>
      </div>

      <?php if (!empty($erros)): ?>
        <div class="erros">
          <ul>
            <?php foreach ($erros as $erro): ?>
              <li><?= h($erro) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="POST" action="editar_pedido_adm.php?id=<?= (int)$idPedido ?>">

        <input type="hidden" name="idpedido" value="<?= (int)$idPedido ?>">

        <h2>Componentes</h2>
        <p class="dica">Ajuste a quantidade de cada item. Use 0 para retirar o componente do pedido.</p>

        <?php foreach ($itens as $item):
            $idComp = (int)$item['IDCOMP'];
            $valorQtd = isset($_POST['qtd'][$idComp]) ? (int)$_POST['qtd'][$idComp] : (int)$item['QTD'];
        ?>
          <div class="item">
            <div class="item-nome">
              <?= h($item['NOME']) ?>
              <small>
                Estoque disponível: <?= (int)$item['ESTOQUE'] ?>
                <?= ((int)$item['ESTOQUE'] <= 0) ? ' (sem estoque: use 0)' : '' ?>
              </small>
            </div>
            <input
              type="number"
              name="qtd[<?= $idComp ?>]"
              min="0"
              max="<?= max(0, (int)$item['ESTOQUE']) ?>"
              value="<?= $valorQtd ?>"
              aria-label="Quantidade de <?= h($item['NOME']) ?>"
            >
          </div>
        <?php endforeach; ?>

        <div class="grid" style="margin-top: 16px;">
          <div>
            <label for="data_retirada">Data de retirada</label>
            <input
              type="date"
              id="data_retirada"
              name="data_retirada"
              min="<?= date('Y-m-d') ?>"
              value="<?= h($valorRetirada) ?>"
              required
            >
          </div>
          <div>
            <label for="data_devolucao">Data de devolução</label>
            <input
              type="date"
              id="data_devolucao"
              name="data_devolucao"
              min="<?= date('Y-m-d') ?>"
              value="<?= h($valorDevolucao) ?>"
              required
            >
          </div>
        </div>

        <div style="margin-top: 16px;">
          <label for="justificativa">Justificativa</label>
          <textarea id="justificativa" name="justificativa" rows="4" required><?= h($valorJustificativa) ?></textarea>
        </div>

        <div style="margin-top: 16px;">
          <label for="resposta">Mensagem para o administrador (opcional)</label>
          <textarea id="resposta" name="resposta" rows="3" placeholder="Ex: reduzi a quantidade e ajustei as datas conforme solicitado."><?= h($_POST['resposta'] ?? '') ?></textarea>
        </div>

        <div class="acoes">
          <button type="submit" class="btn-salvar">Reenviar para análise</button>
          <a href="pedidos_adm.php" class="cancelar">Cancelar</a>
        </div>

      </form>

    </section>
  </div>

<footer>
    <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
</footer>
</body>
</html>
