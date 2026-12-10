<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';
iniciar_sessao();

$aut = $_SESSION['rec_autorizado'] ?? null;
if (!$aut || time() > $aut['expira']) {
    unset($_SESSION['rec_autorizado']);
    header('Location: recuperar_senha.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha     = $_POST['nova_senha'] ?? '';
    $confirmar = $_POST['confirmacao'] ?? '';

    if (strlen($senha) < 8) {
        $erro = 'A senha precisa ter pelo menos 8 caracteres.';
    } elseif ($senha !== $confirmar) {
        $erro = 'As senhas não coincidem. Confira os dois campos.';
    } else {
        $hash = password_hash($senha, PASSWORD_DEFAULT);

        $stmt = $conexao->prepare("UPDATE USUARIO SET SENHA = ? WHERE EMAIL = ?");
        $stmt->bind_param("ss", $hash, $aut['email']);
        $stmt->execute();
        $stmt->close();

        unset($_SESSION['rec_autorizado'], $_SESSION['rec_email'], $_SESSION['codigo_recuperacao']);
        session_regenerate_id(true);

        header('Location: login.php?ok=senha');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Criar nova senha | DRAH</title>
  <link rel="stylesheet" href="estilo_auth.css">
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>

    <h1>Criar nova senha</h1>
    <p class="intro">O código foi validado. Agora, escolha uma nova senha para acessar sua conta do DRAH.</p>

    <?php if ($erro): ?><div class="erro" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>

    <form method="post" action="nova_senha_recuperacao.php">
      <label for="nova_senha">Nova senha</label>
      <input id="nova_senha" name="nova_senha" type="password" minlength="8"
             autocomplete="new-password" aria-describedby="dicaSenha"
             placeholder="Digite sua nova senha" required>
      <small class="dica" id="dicaSenha">Use pelo menos 8 caracteres. Evite usar uma senha que você já utiliza em outros serviços.</small>

      <label for="confirmacao">Confirmar nova senha</label>
      <input id="confirmacao" name="confirmacao" type="password" minlength="8"
             autocomplete="new-password" placeholder="Digite a senha novamente" required>

      <button type="submit">Salvar nova senha</button>
    </form>

    <div class="back"><a href="login.php">Voltar para o login</a></div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>
</body>
</html>
