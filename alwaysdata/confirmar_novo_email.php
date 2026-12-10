<?php
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';

if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header('Location: login.php');
    exit;
}

$idLogado     = (int) ($_SESSION['iduser'] ?? $_SESSION['usuario_id'] ?? 0);
$pendente     = $_SESSION['email_pendente'] ?? null;
$paginaPerfil = ((int) ($_SESSION['tipo'] ?? 0) === 1) ? 'perfil_adm.php' : 'perfil.php';

if (!$pendente || (int) $pendente['iduser'] !== $idLogado) {
    unset($_SESSION['email_pendente']);
    header('Location: ' . $paginaPerfil);
    exit;
}

$erro = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = enviar_link('troca_email', $pendente['email'],
        ['iduser' => $idLogado, 'antigo' => $pendente['antigo']],
        'Confirme seu novo e-mail - DRAH', 'Confirmar novo e-mail');

    if ($r === 'ok')          $info = 'Enviamos um novo link para o novo e-mail.';
    elseif ($r === 'aguarde') $erro = 'Aguarde 1 minuto para pedir outro link.';
    else                      $erro = 'Não foi possível enviar o e-mail agora. Tente novamente.';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Confirmar novo e-mail | DRAH</title>
  <link rel="stylesheet" href="estilo_auth.css">
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>
    <div class="icone" aria-hidden="true">✉</div>
    <h1>Confirme o novo e-mail</h1>
    <p class="intro">Enviamos um e-mail com um botão de confirmação para:</p>
    <p class="email"><?= htmlspecialchars($pendente['email']) ?></p>
    <p class="intro">Clique em <strong>Confirmar novo e-mail</strong> na mensagem. Até confirmar, seu e-mail continua sendo o anterior. O link vale por 2 horas; olhe também o spam.</p>

    <?php if ($erro): ?><div class="erro" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
    <?php if ($info): ?><div class="ok" role="status"><?= htmlspecialchars($info) ?></div><?php endif; ?>

    <form method="post" action="confirmar_novo_email.php" class="reenviar">
      <button type="submit">Enviar o e-mail novamente</button>
    </form>

    <div class="back"><a href="<?= $paginaPerfil ?>">Voltar ao perfil</a></div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>
</body>
</html>
