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
require_once __DIR__ . "/codigo_helper.php";

// Oculta o CPF, mostrando só os últimos dígitos: ***.***.789-00
function mascararCpf($cpf) {
    $d = preg_replace('/\D/', '', (string)$cpf);
    if (strlen($d) === 11) {
      return substr($d, 0, 1) . '**.***.***-*' . substr($d, -1);
    }
    return '***.***.***-**';
}

// Formata telefone: (00) 00000-0000 ou (00) 0000-0000
function formatarTelefone($tel) {
    $d = preg_replace('/\D/', '', (string)$tel);
    if (strlen($d) === 11) {
        return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7, 4);
    }
    if (strlen($d) === 10) {
        return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 4) . '-' . substr($d, 6, 4);
    }
    return (string)$tel;
}

// Busca os dados do usuário logado
$id = $_SESSION['usuario_id'] ?? $_SESSION['iduser'] ?? null;

if ($id === null) {
    header("Location: login.php");
    exit();
}

$sql = "SELECT NOME, CPF, EMAIL, TELEFONE, SENHA FROM USUARIO WHERE IDUSER = ?";
$stmt = $conexao->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$usuario = $result->fetch_assoc();
$stmt->close();

if (!$usuario) {
    header("Location: login.php");
    exit();
}

// Processar atualização
$sucesso = "";
$erro = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nome     = trim($_POST['fullName'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $telefone = preg_replace('/\D/', '', $_POST['phone'] ?? ''); // só números
    $senhaAtual     = $_POST['currentPassword'] ?? '';
    $senha          = $_POST['password'] ?? '';
    $confirmarSenha = $_POST['confirmPassword'] ?? '';
    $solicitouTrocaSenha = ($senhaAtual !== '' || $senha !== '' || $confirmarSenha !== '');

    if (empty($nome) || empty($email)) {
        $erro = "Nome e e-mail são obrigatórios.";
    } elseif (!preg_match('/^[A-Za-z0-9._%+-]+@([A-Za-z0-9-]+\.)*(iffar|iffarroupilha)\.edu\.br$/i',$email)) {
      $erro = "Use um e-mail institucional válido que termine com iffar.edu.br ou iffarroupilha.edu.br.";
    } elseif ($telefone !== '' && !in_array(strlen($telefone), [10, 11])) {
        $erro = "Telefone inválido. Use o formato (00) 00000-0000.";
    } elseif ($solicitouTrocaSenha && ($senhaAtual === '' || $senha === '' || $confirmarSenha === '')) {
        $erro = "Para alterar a senha, preencha a senha atual, a nova senha e a confirmação.";
    } elseif ($solicitouTrocaSenha && !(
        (str_starts_with($usuario['SENHA'], '$2y$') || str_starts_with($usuario['SENHA'], '$2a$'))
            ? password_verify($senhaAtual, $usuario['SENHA'])
            : (($senhaAtual === $usuario['SENHA']) || ($usuario['SENHA'] === md5($senhaAtual)))
    )) {
        $erro = "A senha atual está incorreta.";
    } elseif ($solicitouTrocaSenha && strlen($senha) < 6) {
        $erro = "A nova senha deve ter no mínimo 6 caracteres.";
    } elseif ($solicitouTrocaSenha && !preg_match('/[A-Z]/', $senha)) {
        $erro = "A nova senha deve conter pelo menos uma letra maiúscula.";
    } elseif ($solicitouTrocaSenha && !preg_match('/[a-z]/', $senha)) {
        $erro = "A nova senha deve conter pelo menos uma letra minúscula.";
    } elseif ($solicitouTrocaSenha && !preg_match('/[0-9]/', $senha)) {
        $erro = "A nova senha deve conter pelo menos um número.";
    } elseif ($solicitouTrocaSenha && $senha !== $confirmarSenha) {
        $erro = "A nova senha e a confirmação não coincidem.";
    } elseif (strtolower($email) !== strtolower($usuario['EMAIL']) && email_em_uso($conexao, $email, (int)$id)) {
        $erro = "Este e-mail já está cadastrado em outra conta.";
    } else {
        if ($solicitouTrocaSenha) {
            $hash = password_hash($senha, PASSWORD_BCRYPT);
            $upd = "UPDATE USUARIO SET NOME=?, TELEFONE=?, SENHA=? WHERE IDUSER=?";
            $stmt = $conexao->prepare($upd);
            $stmt->bind_param("sssi", $nome, $telefone, $hash, $id);
        } else {
            $upd = "UPDATE USUARIO SET NOME=?, TELEFONE=? WHERE IDUSER=?";
            $stmt = $conexao->prepare($upd);
            $stmt->bind_param("ssi", $nome, $telefone, $id);
        }

        if ($stmt->execute()) {
            $_SESSION['usuario'] = $nome;
            $sucesso = "Perfil atualizado com sucesso!";
            // Recarrega os dados atualizados
            $usuario['NOME']     = $nome;
            $usuario['TELEFONE'] = $telefone;
            if ($solicitouTrocaSenha) {
                $usuario['SENHA'] = $hash;
            }
        } else {
            $erro = "Erro ao atualizar perfil.";
        }
        $stmt->close();

        // E-mail novo: só é gravado depois de confirmado por código enviado ao próprio endereço
        if ($sucesso !== "" && strtolower($email) !== strtolower($usuario['EMAIL'])) {
            $_SESSION['email_pendente'] = ['iduser' => (int)$id, 'email' => strtolower($email), 'antigo' => $usuario['EMAIL']];
            $r = enviar_link('troca_email', $email, ['iduser' => (int)$id, 'antigo' => $usuario['EMAIL']],
                'Confirme seu novo e-mail - DRAH', 'Confirmar novo e-mail');
            if ($r === 'ok') {
                header("Location: confirmar_novo_email.php");
                exit();
            }
            unset($_SESSION['email_pendente']);
            $sucesso = "";
            $erro = ($r === 'aguarde')
                ? "Os demais dados foram salvos. Aguarde 1 minuto para pedir outro link de confirmação. Seu e-mail continua sendo o anterior."
                : "Os demais dados foram salvos, mas não foi possível enviar o link para o novo e-mail. Seu e-mail continua sendo o anterior.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Perfil | DRAH</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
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
        background:  #00c2c7;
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

    /* CARD CENTRAL DO PERFIL */
    .wrap {
      max-width: 720px;
      margin: 0 auto;
      padding: 0 20px;
    }

    .card {
      background: white;
      border-radius: 16px;
      border: 2px solid #006d77;
      box-shadow: 0 8px 24px rgba(0, 109, 119, 0.25);
      overflow: hidden;
    }

    main {
      padding: 35px 40px;
    }

    .form-header h2 {
      font-size: 20px;
      color: #006d77;
      margin-bottom: 20px;
      padding-bottom: 8px;
      border-bottom: 2px solid #00c2c7;
    }

    .grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 16px;
    }

    label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      margin: 12px 0 5px;
      color: #333;
    }

    input {
      width: 100%;
      padding: 10px 14px;
      border: 2px solid #b7edea;
      border-radius: 8px;
      font-size: 14px;
      background: #E5FFFA;
      color: #333;
      outline: none;
    }

    input:focus {
      border-color: #00c2c7;
    }

    /* CPF não editável */
    input[readonly] {
      background-color: lightgray;
      color: #999;
      cursor: not-allowed;
    }

    input[readonly]:focus {
      border-color: #999;
    }

    .campo-senha {
      position: relative;
      width: 100%;
    }
    .campo-senha input {
      width: 100%;
      padding-right: 45px;
    }

    .ver-senha {
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
      color: #00171A;
      width: 20px;
      text-align: center;
    }
    .ver-senha:hover {
      color: #003F47;
    }
    
    /* MENSAGENS DE FEEDBACK */
    .msg-sucesso {
      background: honeydew;
      border: 1px solid green;
      color: green;
      border-radius: 8px;
      padding: 10px 14px;
      font-size: 14px;
      margin-bottom: 16px;
      text-align: center;
    }

    .msg-erro {
      background: mistyrose;
      border: 1px solid red;
      color: red;
      border-radius: 8px;
      padding: 10px 14px;
      font-size: 14px;
      margin-bottom: 16px;
      text-align: center;
    }

    /* AÇÕES E BOTÕES */
    .actions {
      display: flex;
      gap: 12px;
      margin-top: 28px;
    }

    .btn {
      cursor: pointer;
      font-family: inherit;
    }

    .btn-save {
      background: #00c2c7;
      color: white;
      border: 2px solid #00c2c7;
      padding: 11px 24px;
      border-radius: 20px;
      font-weight: 600;
      font-size: 14px;
    }

    .btn-save:hover {
      background: #006d77;
      border-color: #006d77;
    }

    .btn-cancel {
      background: #E5FFFA;
      color: #006d77;
      border: 2px solid #b7edea;
      padding: 11px 24px;
      border-radius: 20px;
      font-weight: 600;
      font-size: 14px;
      text-decoration: none !important;
      display: inline-block;
    }

    .btn-cancel:hover {
      background: #00c2c7;
      border-color: #00c2c7;
      color: white;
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

    @media (max-width: 600px) {
      .grid-2 { grid-template-columns: 1fr; gap: 0; }
      main { padding: 25px 20px; }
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
            <a href="perfil_adm.php" class="active">Perfil</a> 
            <a href="pedidos_adm.php">Meus Pedidos</a> 
            <a href="carrinho_adm.php">Carrinho</a> 
            <a href="paineladm.php">Painel ADM</a> 
            <a href="logout.php">Logout</a>  
        </nav>
    </header>

  <div class="wrap">
    <section class="card">
      <main>
        <form method="POST" action="perfil_adm.php">

          <div class="form-header">
            <h2>Informações do perfil</h2>
          </div>

          <?php if (!empty($sucesso)): ?>
            <div class="msg-sucesso"><?= htmlspecialchars($sucesso) ?></div>
          <?php endif; ?>

          <?php if (!empty($erro)): ?>
            <div class="msg-erro"><?= htmlspecialchars($erro) ?></div>
          <?php endif; ?>

          <div class="grid-2">
            <div>
              <label for="fullName">Nome completo</label>
              <input id="fullName" name="fullName" type="text"
                value="<?= htmlspecialchars($usuario['NOME']) ?>" required>
            </div>
            <div>
              <label for="cpf">CPF</label>
              <!-- CPF oculto (só últimos dígitos) e não editável -->
              <input id="cpf" type="text"
                value="<?= htmlspecialchars(mascararCpf($usuario['CPF'])) ?>" readonly>
            </div>
          </div>

          <div class="grid-2">
            <div>
              <label for="email">E-mail institucional</label>
              <input id="email" name="email" type="email"
                  value="<?= htmlspecialchars($usuario['EMAIL']) ?>"
                  pattern="[A-Za-z0-9._%+-]+@([A-Za-z0-9-]+\.)*(iffar\.edu\.br|iffarroupilha\.edu\.br)"
                  title="Use um e-mail institucional terminado em iffar.edu.br ou iffarroupilha.edu.br" required>
              <small id="emailAviso" style="color: red; display:none; font-size:13px;">
                  O e-mail deve terminar em iffar.edu.br ou aluno.iffar.edu.br
              </small>

            </div>
            <div>
              <label for="phone">Telefone</label>
              <input id="phone" name="phone" type="tel"
                placeholder="(00) 00000-0000" maxlength="15"
                value="<?= htmlspecialchars(formatarTelefone($usuario['TELEFONE'])) ?>">
            </div>
          </div>

          <div class="grid-2">
            <div>
              <label for="currentPassword">Senha atual</label>
              <div class="campo-senha">
                <input id="currentPassword" name="currentPassword" type="password" placeholder="Digite sua senha atual" autocomplete="current-password">
                <i class="fa-solid fa-eye ver-senha" onclick="mostrarSenha('currentPassword', this)"></i>
              </div>
            </div>
            <div>
              <label for="password">Nova senha</label>
              <div class="campo-senha">
                <input id="password" name="password" type="password" placeholder="••••••••" autocomplete="new-password">
                <i class="fa-solid fa-eye ver-senha" onclick="mostrarSenha('password', this)"></i>
              </div>
            </div>
          </div>

          <div>
            <label for="confirmPassword">Confirmar nova senha</label>
            <div class="campo-senha">
              <input id="confirmPassword" name="confirmPassword" type="password" placeholder="••••••••" autocomplete="new-password">
              <i class="fa-solid fa-eye ver-senha" onclick="mostrarSenha('confirmPassword', this)"></i>
            </div>
            <small style="display:block; margin-top:6px; color:#555; font-size:12px;">
              A nova senha deve ter no mínimo 6 caracteres, incluindo uma letra maiúscula, uma letra minúscula e um número.
            </small>
          </div>

          <div class="actions">
            <button class="btn btn-save" type="submit">Salvar alterações</button>
            <a href="catalogo_adm.php" class="btn btn-cancel">Cancelar</a>
          </div>

        </form>
      </main>
    </section>
  </div>

  <script>
    // Máscara de telefone: (00) 00000-0000 / (00) 0000-0000
    const phone = document.getElementById('phone');

    function mascaraTelefone(valor) {
      const d = valor.replace(/\D/g, '').slice(0, 11);
      if (d.length > 10) return d.replace(/^(\d{2})(\d{5})(\d{0,4}).*/, '($1) $2-$3');
      if (d.length > 6)  return d.replace(/^(\d{2})(\d{4})(\d{0,4}).*/, '($1) $2-$3');
      if (d.length > 2)  return d.replace(/^(\d{2})(\d{0,5})/, '($1) $2');
      if (d.length > 0)  return '(' + d;
      return '';
    }

    phone.addEventListener('input', () => {
      phone.value = mascaraTelefone(phone.value);
 });
      function mostrarSenha(id, icone) {
      const campo = document.getElementById(id);

      if (campo.type === "password") {
        campo.type = "text";
        icone.classList.replace("fa-eye", "fa-eye-slash");
      } else {
        campo.type = "password";
        icone.classList.replace("fa-eye-slash", "fa-eye");
      }
    }
   ;
  </script>

  <footer>
        <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
    </footer>
</body>
</html>
