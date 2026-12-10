<?php
session_start();

// Se já estiver logado, redireciona para a página principal
if (isset($_SESSION['logado']) && $_SESSION['logado'] === true) {

    if ($_SESSION['tipo'] == 1) {
        header("Location: index_adm.php");
    } else {
        header("Location: index_padrao.php");
    }

    exit();
}


// ─── Configuração do banco ───────────────────────────────────────────────────
require_once __DIR__ . "/config.php";

$erro = "";

// ─── PROCESSAR LOGIN (só quando vier POST) ───────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cpf = preg_replace('/\D/', '', trim($_POST["usuario"] ?? ""));
    $senha = $_POST["senha"] ?? "";

    if ($cpf === "" || $senha === "") {
        $erro = "Preencha o CPF e a senha.";
    } else {
        // Busca o usuário pelo CPF na tabela USUARIO
        $query = "SELECT IDUSER, NOME, SENHA, TIPOUSUA FROM USUARIO WHERE CPF = ? LIMIT 1";
        $stmt  = $conexao->prepare($query);

        // Verifica se o prepare() funcionou
        if (!$stmt) {
            $erro = "Erro interno ao preparar consulta: " . $conexao->error;
        } else {
            $stmt->bind_param("s", $cpf);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $dados = $result->fetch_assoc();

                // Verifica se a senha no banco usa password_hash (começa com $2y$)
                // Se não usar, compara direto (menos seguro - ideal migrar para hash)
                $senhaValida = false;

                if (str_starts_with($dados["SENHA"], '$2y$') || str_starts_with($dados["SENHA"], '$2a$')) {
                    // Senha armazenada com bcrypt (password_hash)
                    $senhaValida = password_verify($senha, $dados["SENHA"]);
                } else {
                    // Senha armazenada em texto puro ou outro hash — compara direto
                    // ATENÇÃO: migre para password_hash() assim que possível!
                    $senhaValida = ($senha === $dados["SENHA"]) || ($dados["SENHA"] === md5($senha));
                }

                if ($senhaValida) {
                    // Evita fixação de sessão
                    session_regenerate_id(true);

                    // Migra senhas antigas (texto puro / MD5) para bcrypt automaticamente
                    if (password_needs_rehash($dados["SENHA"], PASSWORD_DEFAULT)) {
                        try {
                            $novoHash = password_hash($senha, PASSWORD_DEFAULT);
                            $up = $conexao->prepare("UPDATE USUARIO SET SENHA = ? WHERE IDUSER = ?");
                            $up->bind_param("si", $novoHash, $dados["IDUSER"]);
                            $up->execute();
                            $up->close();
                        } catch (Throwable $e) {
                            error_log("Falha ao atualizar hash da senha: " . $e->getMessage());
                        }
                    }

                    // ── Sessões ──────────────────────────────────────────────
                    $_SESSION["logado"]      = true;
                    $_SESSION["iduser"]      = $dados["IDUSER"];
                    $_SESSION["usuario"]     = $dados["NOME"];
                    $_SESSION["tipo"]        = $dados["TIPOUSUA"];

                    if ($dados["TIPOUSUA"] == 1) {
                        header("Location: index_adm.php");
                    } else {
                        header("Location: index_padrao.php");
                    }

                    exit();
                } else {
                    $erro = "CPF ou senha inválidos.";
                }
            } else {
                $erro = "CPF ou senha inválidos.";
            }
        }
    }

    // Se houver erro, volta para o HTML com a mensagem na URL
    if (!empty($erro)) {
        header("Location: login.php?erro=" . urlencode($erro));
        exit();
    }

    if (isset($stmt)) {
        $stmt->close();
    }
}

$conexao->close();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login – DRAH</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: Arial, sans-serif;
      background-color: #fff2e5;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
    }

    .container {
      width: 90%;
      max-width: 420px;
      background: #fff;
      padding: 32px 28px;
      border-radius: 14px;
      box-shadow: 0 4px 16px rgba(117, 31, 0, .25);
    }

    .logo {
      display: flex;
      justify-content: center;
      margin-bottom: 24px;
    }
    .logo img {
      height: 85px;
      max-width: 100%;
      object-fit: contain;
    }

    .ok {
      background: #eaf7ee;
      border: 1px solid #5cb97a;
      color: #205b30;
      border-radius: 8px;
      padding: 10px 14px;
      font-size: 14px;
      margin-bottom: 14px;
      text-align: center;
    }

    .erro {
      background: #ffe5e5;
      border: 1px solid #ff4d4d;
      color: #b30000;
      border-radius: 8px;
      padding: 10px 14px;
      font-size: 14px;
      margin-bottom: 14px;
      text-align: center;
    }

    input {
      display: block;
      width: 100%;
      padding: 14px;
      margin: 10px 0;
      border: 2px solid #ffb084;
      border-radius: 8px;
      font-size: 16px;
      background: #fff2e5;
      color: #333;
      transition: border-color .2s;
    }
    input:focus {
      border-color: #ff7f50;
      outline: none;
      background: #fff;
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
      top: 35%;
      cursor: pointer;
      color: #1A0700;
      width: 20px;
      text-align: center;
    }
    .ver-senha:hover {
      color: #751F00;
    }

    button {
      display: block;
      width: 100%;
      padding: 14px;
      margin-top: 20px;
      background: #ff7f50;
      border: none;
      border-radius: 8px;
      font-size: 17px;
      font-weight: bold;
      color: #fff;
      cursor: pointer;
      transition: background .25s;
    }
    button:hover { background: #ed5721; }

    .criarConta {
      text-align: center;
      margin-top: 20px;
      font-size: 15px;
    }
    .criarConta a {
      color: #ff7f50;
      font-weight: bold;
      text-decoration: none;
      transition: color .2s;
    }
    .criarConta a:hover { color: #ed5721; }

    .esqueciSenha a {
      color: #751F00;
      font-weight: bold;
      text-decoration: none;
      font-size: 14px;
      transition: color .2s;
    }
    .esqueciSenha a:hover { color: #ed5721; }

    footer {
        bottom: 15px;
        font-size: 12px;
        color: #333;
        text-align: center;
        margin-top: 50px;
    }
  </style>
</head>

<body>
  <div class="container">

    <div class="logo">
      <img src="imagens/logo_laranja.png" alt="Logo DRAH" />
    </div>

    <?php
      $chaveOk = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : '';
      $msgOk = [
        'cadastro' => 'E-mail confirmado',
        'senha'    => 'Senha alterada com sucesso',
      ][$chaveOk] ?? '';
      if ($msgOk !== ''):
    ?>
<div class="ok"><?= htmlspecialchars($msgOk) ?></div>
    <?php endif; ?>

    <?php if (!empty($_GET['erro'])): ?>
      <div class="erro"><?= htmlspecialchars($_GET['erro']) ?></div>
    <?php endif; ?>

    
    <form method="POST" action="login.php">
      <input
        type="text"
        name="usuario"
        placeholder="Digite seu CPF"
        value="<?= htmlspecialchars($_POST['usuario'] ?? '') ?>"
        required
      />
      <div class="campo-senha">
        <input
          type="password"
          id="senha"
          name="senha"
          placeholder="Digite sua senha"
          required
        />
        <i class="fa-solid fa-eye ver-senha" onclick="mostrarSenha('senha', this)"></i>
      </div>

       <div class="esqueciSenha">
        <a href="recuperar_senha.php">Esqueci minha senha</a>
      </div>
      <button type="submit">Entrar</button>

      <script>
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
      </script>
    </form>

    <div class="criarConta">
      <a href="cadastro_tipo.html">Criar conta</a>
    </div>
    <div class="criarConta">
      <a href="index.php">Continuar sem login</a>
    </div>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </div>
</body>
</html>
