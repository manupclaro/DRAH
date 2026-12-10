<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';
iniciar_sessao();

$p = $_SESSION['cadastro_pendente'] ?? null;
if (!$p) {
    header('Location: cadastro_tipo.html');
    exit;
}

$erro = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = enviar_link('cadastro', $p['email'], [
        'nome'      => $p['nome'],
        'telefone'  => $p['telefone'],
        'cpf'       => $p['cpf'],
        'senha'     => $p['senha'],
        'nivel'     => $p['tipo'],
        'codigoadm' => $p['codigoadm'],
    ], 'Confirme seu e-mail - DRAH', 'Confirmar meu e-mail');

    if ($r === 'ok')          $info = 'Enviamos um novo e-mail.';
    elseif ($r === 'aguarde') $erro = 'Aguarde 1 minuto para pedir outro e-mail.';
    else                      $erro = 'Não foi possível enviar o e-mail. Motivo: ' . erro_email();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verifique seu e-mail | DRAH</title>
  <link rel="stylesheet" href="estilo_auth.css">
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>
    <div class="icone" aria-hidden="true">✉</div>
    <h1>Verifique seu e-mail</h1>
    <p class="intro">Enviamos um e-mail com um botão de confirmação para:</p>
    <p class="email"><?= htmlspecialchars($p['email']) ?></p>
    <p class="intro">Abra o e-mail e clique em <strong>Confirmar meu e-mail</strong> para concluir o cadastro. Se não encontrar, olhe também a pasta de spam.</p>

    <?php if ($erro): ?><div class="erro" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
    <?php if ($info): ?><div class="ok" role="status"><?= htmlspecialchars($info) ?></div><?php endif; ?>

    <form method="post" action="confirmar_email.php" class="reenviar">
      <button type="submit">Enviar o e-mail novamente</button>
    </form>

    <div class="back"><a href="cadastro_tipo.html">Voltar para o cadastro</a></div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>
</body>
</html>
