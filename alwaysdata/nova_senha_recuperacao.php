<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';
iniciar_sessao();

$aut = $_SESSION['rec_autorizado'] ?? null;
if (!$aut) {
    unset($_SESSION['rec_autorizado']);
    header('Location: recuperar_senha.php');
    exit;
}
if (time() > $aut['expira']) {
    unset($_SESSION['rec_autorizado']);
    header('Location: recuperar_senha.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha     = $_POST['nova_senha'] ?? '';
    $confirmar = $_POST['confirmacao'] ?? '';

    $temLetra  = preg_match('/[A-Za-z]/', $senha) === 1;
    $temNumero = preg_match('/\d/', $senha) === 1;

    if (strlen($senha) < 6) {
        $erro = 'A senha deve ter no mínimo 6 caracteres, incluindo letras e números.';
    } elseif (!$temLetra) {
        $erro = 'A senha deve ter no mínimo 6 caracteres, incluindo letras e números.';
    } elseif (!$temNumero) {
        $erro = 'A senha deve ter no mínimo 6 caracteres, incluindo letras e números.';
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
  <title>Criar nova senha - DRAH</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="estilo_auth.css">
  <style>
    .campo-senha {
      position: relative;
      width: 100%;
      margin: 6px 0 10px;
    }

    .campo-senha input {
      width: 100%;
      margin: 0;
      padding-right: 45px;
      box-sizing: border-box;
    }

    .campo-senha input::-ms-reveal,
    .campo-senha input::-ms-clear {
      display: none;
    }

    .ver-senha {
      position: absolute;
      right: 10px;
      top: 50%;
      transform: translateY(-50%);
      z-index: 10;
      padding: 6px;
      cursor: pointer;
      pointer-events: auto;
      user-select: none;
      color: #1A0700;
      text-align: center;
    }

    .ver-senha:hover {
      color: #751F00;
    }
  </style>
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>

    <h1>Criar nova senha</h1>
    <p class="intro">O código foi validado. Agora, escolha uma nova senha para acessar sua conta do DRAH.</p>

    <?php if ($erro): ?><div class="erro" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>

    <form method="post" action="nova_senha_recuperacao.php">
      <label for="nova_senha">Nova senha</label>
      <div class="campo-senha">
        <input id="nova_senha" name="nova_senha" type="password"
               minlength="6" pattern="(?=.*[A-Za-z])(?=.*\d).{6,}"
               title="A senha deve ter no mínimo 6 caracteres, incluindo letras e números"
               autocomplete="new-password" aria-describedby="dicaSenha"
               placeholder="Digite sua nova senha" required>
        <i class="fa-solid fa-eye ver-senha" aria-label="Mostrar ou ocultar senha"></i>
      </div>
      <small class="dica" id="dicaSenha">A senha deve ter no mínimo 6 caracteres, incluindo letras e números.</small>

      <label for="confirmacao">Confirmar nova senha</label>
      <div class="campo-senha">
        <input id="confirmacao" name="confirmacao" type="password"
               minlength="6" autocomplete="new-password"
               placeholder="Digite a senha novamente" required>
        <i class="fa-solid fa-eye ver-senha" aria-label="Mostrar ou ocultar senha"></i>
      </div>
      <small id="senhaAviso" style="color:#b30000; display:none; font-size:13px; margin-bottom:10px;">As senhas não coincidem</small>

      <button type="submit">Salvar nova senha</button>
    </form>

    <div class="back"><a href="login.php">Voltar para o login</a></div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>

  <script>
    document.querySelectorAll('.ver-senha').forEach(function (icone) {
      icone.addEventListener('click', function () {
        const bloco = this.closest('.campo-senha');
        if (!bloco) return;
        const campo = bloco.querySelector('input');
        if (!campo) return;

        if (campo.type === 'password') {
          campo.type = 'text';
          this.classList.remove('fa-eye');
          this.classList.add('fa-eye-slash');
        } else {
          campo.type = 'password';
          this.classList.remove('fa-eye-slash');
          this.classList.add('fa-eye');
        }
      });
    });

    (function () {
      const senha = document.getElementById('nova_senha');
      const confirmarSenha = document.getElementById('confirmacao');
      const senhaAviso = document.getElementById('senhaAviso');
      if (!senha || !confirmarSenha || !senhaAviso) return;

      function validarSenhas() {
        const iguais = senha.value === confirmarSenha.value;
        senhaAviso.style.display = (confirmarSenha.value.length > 0 && !iguais) ? 'block' : 'none';
        confirmarSenha.setCustomValidity(iguais ? '' : 'As senhas não coincidem');
      }

      senha.addEventListener('input', validarSenhas);
      confirmarSenha.addEventListener('input', validarSenhas);
      if (senha.form) {
        senha.form.addEventListener('submit', validarSenhas);
      }
    })();
  </script>
</body>
</html>