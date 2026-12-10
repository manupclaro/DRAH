<?php
// Página aberta pelo botão do e-mail de confirmação (cadastro ou troca de e-mail).
// Ao abrir o link, a confirmação acontece na hora.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/codigo_helper.php';

$token = $_POST['t'] ?? $_GET['t'] ?? '';
$d = token_ler(is_string($token) ? $token : '');

$estado = 'invalido';   // invalido | confirmar | sucesso_cadastro | sucesso_email | erro
$msg    = '';

// Confere se o link traz tudo o que precisa
if ($d) {
    $tipo = $d['tipo'] ?? '';
    if ($tipo === 'cadastro' && isset($d['nome'], $d['email'], $d['telefone'], $d['cpf'], $d['senha'], $d['nivel'], $d['codigoadm'])) {
        $estado = 'confirmar';
    } elseif ($tipo === 'troca_email' && isset($d['iduser'], $d['antigo'], $d['email'])) {
        $estado = 'confirmar';
    } else {
        $d = null;
    }
}

if ($estado === 'confirmar') {   // confirma direto ao abrir o link

    if ($d['tipo'] === 'cadastro') {
        // Em $d['tipo'] o link guarda 'cadastro'; o tipo de usuário (0/1) vem em $d['nivel']
        $nivel = (int) ($d['nivel'] ?? 0);
        try {
            $conexao->begin_transaction();

            $stmt = $conexao->prepare("INSERT INTO USUARIO (nome, email, telefone, cpf, senha, tipousua) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssi", $d['nome'], $d['email'], $d['telefone'], $d['cpf'], $d['senha'], $nivel);
            $stmt->execute();
            $stmt->close();

            if ($nivel === 1) {
                $up = $conexao->prepare("UPDATE CODIGO_ADM SET USADO = 1 WHERE CODIGO = ? AND USADO = 0");
                $up->bind_param("s", $d['codigoadm']);
                $up->execute();
                $afetadas = $up->affected_rows;
                $up->close();
                if ($afetadas !== 1) {
                    throw new Exception('codigo_usado');
                }
            }

            $conexao->commit();
            $estado = 'sucesso_cadastro';

        } catch (Throwable $e) {
            $conexao->rollback();
            $estado = 'erro';
            if ($e->getMessage() === 'codigo_usado') {
                $msg = 'O código de administrador informado no cadastro é inválido ou já foi utilizado. Refaça o cadastro.';
            } elseif ($e instanceof mysqli_sql_exception && $e->getCode() == 1062) {
                $msg = 'Este link já foi usado ou o CPF/e-mail já está cadastrado. Se a conta já existe, é só fazer login.';
            } else {
                error_log('Erro ao criar usuário: ' . $e->getMessage());
                $msg = 'Erro inesperado ao criar a conta. Tente fazer o cadastro novamente.';
            }
        }

    } else { // troca_email
        try {
            $idUser = (int) $d['iduser'];
            if (email_em_uso($conexao, $d['email'], $idUser)) {
                $estado = 'erro';
                $msg = 'Este e-mail passou a pertencer a outra conta. Escolha outro no seu perfil.';
            } else {
                // Só troca se a conta ainda estiver com o e-mail antigo: o link vale uma vez só
                $stmt = $conexao->prepare("UPDATE USUARIO SET EMAIL = ? WHERE IDUSER = ? AND EMAIL = ?");
                $stmt->bind_param("sis", $d['email'], $idUser, $d['antigo']);
                $stmt->execute();
                $afetadas = $stmt->affected_rows;
                $stmt->close();

                if ($afetadas === 1) {
                    $estado = 'sucesso_email';
                } else {
                    $estado = 'erro';
                    $msg = 'Este link já foi usado ou o e-mail da conta mudou desde o pedido. Se precisar, altere o e-mail novamente no perfil.';
                }
            }
        } catch (Throwable $e) {
            error_log('Erro ao trocar e-mail: ' . $e->getMessage());
            $estado = 'erro';
            $msg = 'Não foi possível salvar o novo e-mail. Tente novamente pelo perfil.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex">
  <title>Confirmar e-mail | DRAH</title>
  <link rel="stylesheet" href="estilo_auth.css">
</head>
<body>
  <main class="container">
    <div class="logo"><img src="imagens/logo_laranja.png" alt="Logo DRAH"></div>

    <?php if ($estado === 'confirmar'): ?>
      <div class="icone" aria-hidden="true">✉</div>
      <h1>Confirmar e-mail</h1>
      <?php if ($d['tipo'] === 'cadastro'): ?>
        <p class="intro">Clique no botão para confirmar o e-mail abaixo e criar a conta de <strong><?= htmlspecialchars($d['nome']) ?></strong>.</p>
      <?php else: ?>
        <p class="intro">Clique no botão para confirmar o novo e-mail da sua conta:</p>
      <?php endif; ?>
      <p class="email"><?= htmlspecialchars($d['email']) ?></p>
      <form method="post" action="verificar_email.php">
        <input type="hidden" name="t" value="<?= htmlspecialchars((string) $token) ?>">
        <button type="submit">Confirmar e-mail</button>
      </form>

    <?php elseif ($estado === 'sucesso_cadastro'): ?>
      <div class="icone" aria-hidden="true">✔</div>
      <h1>E-mail confirmado!</h1>
      <div class="ok" role="status">Sua conta foi criada. Agora é só fazer login.</div>
      <div class="back"><a href="login.php?ok=cadastro">Ir para o login</a></div>

    <?php elseif ($estado === 'sucesso_email'): ?>
      <div class="icone" aria-hidden="true">✔</div>
      <h1>E-mail atualizado!</h1>
      <div class="ok" role="status">Seu novo e-mail foi confirmado e salvo.</div>
      <div class="back"><a href="login.php">Ir para o login</a></div>

    <?php elseif ($estado === 'erro'): ?>
      <h1>Não foi possível confirmar</h1>
      <div class="erro" role="alert"><?= htmlspecialchars($msg) ?></div>
      <div class="back"><a href="login.php">Ir para o login</a></div>

    <?php else: ?>
      <h1>Link inválido</h1>
      <div class="erro" role="alert">Este link é inválido ou expirou. Refaça o cadastro, ou peça um novo link pelo seu perfil.</div>
      <div class="back"><a href="login.php">Ir para o login</a></div>
    <?php endif; ?>

    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </main>
</body>
</html>
