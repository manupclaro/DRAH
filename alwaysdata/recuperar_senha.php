<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';
iniciar_sessao();

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Digite um e-mail válido.';
    } else {
        $_SESSION['rec_email'] = $email;
        unset($_SESSION['rec_autorizado']);

        $stmt = $conexao->prepare("SELECT IDUSER FROM USUARIO WHERE EMAIL = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $existe = $stmt->get_result()->num_rows === 1;
        $stmt->close();

        if ($existe) {
            $r = enviar_codigo('recuperacao', $email, 'Recuperação de senha - DRAH');
            if ($r === 'falha') {
                $erro = 'Não foi possível enviar o e-mail. Motivo: ' . erro_email();
            }
        } else {
            unset($_SESSION['codigo_recuperacao']);
        }

        // Mesma resposta exista a conta ou não (não revela quais e-mails estão cadastrados)
        if ($erro === '') {
            header('Location: verificar_codigo_recuperacao.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Recuperar conta | DRAH</title>
  <link rel="stylesheet" href="estilo_auth.css">
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>

    <h1>Recuperar minha conta</h1>
    <p class="intro">
      Esqueceu sua senha? Informe o e-mail institucional cadastrado no DRAH.
      Enviaremos um código para que você possa criar uma nova senha.
    </p>

    <?php if ($erro): ?><div class="erro" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>

    <form method="post" action="recuperar_senha.php">
      <label for="email">E-mail cadastrado</label>
      <input id="email" name="email" type="email" placeholder="seunome@iffar.edu.br"
             autocomplete="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
      <small class="dica">Use o mesmo endereço de e-mail informado no cadastro.</small>
      <button type="submit">Enviar código por e-mail</button>
    </form>

    <div class="back"><a href="login.php">Voltar para o login</a></div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>
</body>
</html>
