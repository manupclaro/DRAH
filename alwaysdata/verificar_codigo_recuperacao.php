<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';
iniciar_sessao();

$email = $_SESSION['rec_email'] ?? '';
if ($email === '') {
    header('Location: recuperar_senha.php');
    exit;
}

$erro = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? 'confirmar';

    if ($acao === 'reenviar') {
        $stmt = $conexao->prepare("SELECT IDUSER FROM USUARIO WHERE EMAIL = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $existe = $stmt->get_result()->num_rows === 1;
        $stmt->close();

        if ($existe) {
            $r = enviar_codigo('recuperacao', $email, 'Recuperação de senha - DRAH');
            if ($r === 'aguarde')    $erro = 'Aguarde 1 minuto para solicitar outro código.';
            elseif ($r === 'falha')  $erro = 'Não foi possível enviar o e-mail agora. Tente novamente.';
            else                     $info = 'Se o e-mail estiver cadastrado, enviamos um novo código. O anterior deixou de valer.';
        } else {
            $info = 'Se o e-mail estiver cadastrado, enviamos um novo código. O anterior deixou de valer.';
        }
    } else {
        $digitos = ler_digitos_codigo();

        if ($digitos === '') {
            $erro = 'Digite os 6 dígitos do código.';
        } elseif (!verificar_codigo('recuperacao', $email, $digitos)) {
            $erro = 'Código incorreto ou expirado. Cada código só pode ser usado uma vez: solicite um novo código.';
        } else {
            // Libera a tela de nova senha por 15 minutos
            $_SESSION['rec_autorizado'] = ['email' => $email, 'expira' => time() + 900];
            unset($_SESSION['rec_email']);
            header('Location: nova_senha_recuperacao.php');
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
  <title>Verificar código | DRAH</title>
  <link rel="stylesheet" href="estilo_auth.css">
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>
    <div class="icone" aria-hidden="true">✉</div>
    <h1>Digite o código</h1>
    <p class="intro">Se o e-mail abaixo estiver cadastrado, enviamos um código de 6 dígitos para ele:</p>
    <p class="email"><?= htmlspecialchars($email) ?></p>

    <?php if ($erro): ?><div class="erro" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
    <?php if ($info): ?><div class="ok" role="status"><?= htmlspecialchars($info) ?></div><?php endif; ?>

    <form method="post" action="verificar_codigo_recuperacao.php">
      <input type="hidden" name="acao" value="confirmar">
      <div class="codigo" aria-label="Código de seis dígitos">
        <?php foreach (['Primeiro','Segundo','Terceiro','Quarto','Quinto','Sexto'] as $n): ?>
          <input name="d[]" aria-label="<?= $n ?> dígito" inputmode="numeric" maxlength="1" autocomplete="off" required>
        <?php endforeach; ?>
      </div>
      <button type="submit">Verificar código</button>
    </form>

    <form method="post" action="verificar_codigo_recuperacao.php" class="reenviar">
      <input type="hidden" name="acao" value="reenviar">
      <button type="submit">Solicitar novo código</button>
    </form>

    <div class="back">
      <a href="recuperar_senha.php">Usar outro e-mail</a><br>
      <a href="login.php">Voltar para o login</a>
    </div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>
  <script src="codigo.js"></script>
</body>
</html>
