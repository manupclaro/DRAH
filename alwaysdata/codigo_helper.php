<?php
require_once __DIR__ . '/config_email.php';

// Descobre o endereço do site sozinho (se não estiver no config_email.php)
if (!defined('SITE_URL')) {
    $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $pasta   = rtrim(str_replace(chr(92), '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    define('SITE_URL', $esquema . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $pasta);
}
// Chave interna dos links de confirmação (não precisa configurar)
if (!defined('APP_SEGREDO')) {
    define('APP_SEGREDO', 'drah-2mb-ppi-chave-interna-dos-links');
}

const CODIGO_VALIDADE  = 7200; // 2 horas
const CODIGO_INTERVALO = 60;   // segundos entre reenvios

// Inicia a sessão com tempo de vida compatível com a validade do código
function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.gc_maxlifetime', (string) CODIGO_VALIDADE);
        session_set_cookie_params(['lifetime' => 0, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

// Último erro de envio de e-mail (para mostrar na tela e facilitar achar o problema)
function erro_email(): string
{
    return (string) ($GLOBALS['ERRO_EMAIL'] ?? '');
}

function enviar_email(string $para, string $assunto, string $html, string $texto): bool
{
    $GLOBALS['ERRO_EMAIL'] = '';
    if (SMTP_PASS === '' || SMTP_PASS === 'COLE_AQUI_A_SENHA_DE_APP') {
        $GLOBALS['ERRO_EMAIL'] = 'A senha do e-mail (SMTP_PASS) ainda não foi preenchida no config_email.php.';
        return false;
    }
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    } elseif (is_file(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
        require_once __DIR__ . '/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/PHPMailer/src/SMTP.php';
    } else {
        error_log('PHPMailer não encontrado (vendor/ ou PHPMailer/).');
        $GLOBALS['ERRO_EMAIL'] = 'PHPMailer não encontrado na pasta do site (esperado em vendor/ ou PHPMailer/src/).';
        return false;
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port    = SMTP_PORT;
        // Evita erro de certificado SSL no XAMPP/Windows
        $mail->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($para);
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $html;
        $mail->AltBody = $texto;
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('Erro ao enviar e-mail: ' . $e->getMessage());
        $GLOBALS['ERRO_EMAIL'] = (isset($mail) && $mail->ErrorInfo !== '') ? $mail->ErrorInfo : $e->getMessage();
        return false;
    }
}

/**
 * Gera um código de 6 dígitos, guarda o HASH dele na sessão e envia por e-mail.
 * $finalidade: 'cadastro' ou 'recuperacao'.
 * Retorna: 'ok' | 'aguarde' (reenvio muito rápido) | 'falha' (e-mail não saiu)
 */
function enviar_codigo(string $finalidade, string $email, string $assunto): string
{
    iniciar_sessao();
    $chave = 'codigo_' . $finalidade;
    $email = strtolower(trim($email));

    $atual = $_SESSION[$chave] ?? null;
    if ($atual && (time() - $atual['enviado_em']) < CODIGO_INTERVALO) {
        return 'aguarde';
    }

    $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    $_SESSION[$chave] = [
        'hash'       => password_hash($codigo, PASSWORD_DEFAULT),
        'email'      => $email,
        'expira'     => time() + CODIGO_VALIDADE,
        'enviado_em' => time(),
    ];

    $texto = "Seu código de verificação do DRAH é: $codigo. Ele vale por 2 horas e só pode ser usado uma vez. "
           . "Se você não solicitou, ignore este e-mail.";
    $html  = '<div style="font-family:Arial,sans-serif;max-width:420px">'
           . '<h2>DRAH</h2><p>Seu código de verificação é:</p>'
           . '<p style="font-size:32px;font-weight:bold;letter-spacing:6px">' . $codigo . '</p>'
           . '<p>Ele vale por <strong>2 horas</strong> e só pode ser usado <strong>uma vez</strong>.</p>'
           . '<p style="color:#666;font-size:13px">Se você não solicitou este código, ignore este e-mail.</p></div>';

    if (!enviar_email($email, $assunto, $html, $texto)) {
        unset($_SESSION[$chave]);
        return 'falha';
    }
    return 'ok';
}

/**
 * Confere o código. UMA tentativa: o código é apagado logo ao ser conferido,
 * seja o resultado certo ou errado (uso único).
 */
function verificar_codigo(string $finalidade, string $email, string $digitado): bool
{
    iniciar_sessao();
    $chave = 'codigo_' . $finalidade;

    $dados = $_SESSION[$chave] ?? null;
    unset($_SESSION[$chave]);

    if (!$dados || time() > $dados['expira']) {
        return false;
    }
    if (!hash_equals($dados['email'], strtolower(trim($email)))) {
        return false;
    }
    return password_verify($digitado, $dados['hash']);
}

// Junta os 6 campos (d[]) em uma string; devolve '' se não forem 6 dígitos
function ler_digitos_codigo(): string
{
    $campos = array_filter((array) ($_POST['d'] ?? []), 'is_string');
    $texto  = implode('', $campos);
    return preg_match('/^\d{6}$/', $texto) ? $texto : '';
}

// Verifica se o e-mail já pertence a outra conta (ignora a conta de id $ignorarId)
function email_em_uso(mysqli $conexao, string $email, int $ignorarId = 0): bool
{
    $stmt = $conexao->prepare("SELECT IDUSER FROM USUARIO WHERE EMAIL = ? AND IDUSER <> ? LIMIT 1");
    $stmt->bind_param("si", $email, $ignorarId);
    $stmt->execute();
    $existe = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $existe;
}

// ─────────────────────────────────────────────────────────────────────────────
// LINK DE CONFIRMAÇÃO POR E-MAIL (sem guardar nada no banco)
// Os dados ficam DENTRO do link, criptografados e assinados com APP_SEGREDO.
// ─────────────────────────────────────────────────────────────────────────────
function segredo_valido(): bool
{
    return defined('APP_SEGREDO') && APP_SEGREDO !== '' && APP_SEGREDO !== 'TROQUE_ESTE_VALOR';
}

function token_criar(array $dados): string
{
    if (!segredo_valido()) {
        throw new RuntimeException('APP_SEGREDO não configurado em config_email.php');
    }
    $dados['exp'] = time() + CODIGO_VALIDADE;
    $json  = gzdeflate(json_encode($dados, JSON_UNESCAPED_UNICODE));
    $chave = hash('sha256', APP_SEGREDO, true);
    $iv    = random_bytes(12);
    $tag   = '';
    $cifra = openssl_encrypt($json, 'aes-256-gcm', $chave, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cifra === false) {
        throw new RuntimeException('Falha ao criptografar o link');
    }
    return rtrim(strtr(base64_encode($iv . $tag . $cifra), '+/', '-_'), '=');
}

// Devolve os dados do link, ou null se for inválido, adulterado ou expirado
function token_ler(string $token): ?array
{
    if ($token === '' || !segredo_valido()) return null;
    $bin = base64_decode(strtr($token, '-_', '+/'), true);
    if ($bin === false || strlen($bin) < 30) return null;

    $chave = hash('sha256', APP_SEGREDO, true);
    $json  = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $chave, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    if ($json === false) return null;

    $json = @gzinflate($json);
    if ($json === false) return null;

    $dados = json_decode($json, true);
    if (!is_array($dados) || (int) ($dados['exp'] ?? 0) < time()) return null;
    return $dados;
}

/**
 * Envia por e-mail um link com botão de confirmação.
 * $tipo: 'cadastro' ou 'troca_email'. $dados: o que será confirmado (vai dentro do link).
 * Retorna: 'ok' | 'aguarde' (reenvio em menos de 1 minuto) | 'falha'
 */
function enviar_link(string $tipo, string $email, array $dados, string $assunto, string $textoBotao): string
{
    iniciar_sessao();
    $email = strtolower(trim($email));
    $chave = $tipo . '|' . $email;

    $ultimo = $_SESSION['link_envio'][$chave] ?? 0;
    if (time() - $ultimo < CODIGO_INTERVALO) {
        return 'aguarde';
    }

    try {
        $dados['tipo']  = $tipo;
        $dados['email'] = $email;
        $link = rtrim(SITE_URL, '/') . '/verificar_email.php?t=' . token_criar($dados);
    } catch (Throwable $e) {
        error_log('Erro ao gerar link: ' . $e->getMessage());
        $GLOBALS['ERRO_EMAIL'] = 'Falha ao gerar o link: ' . $e->getMessage();
        return 'falha';
    }

    $linkSeguro = htmlspecialchars($link, ENT_QUOTES);
    $botao      = htmlspecialchars($textoBotao);
    $texto = "$textoBotao: abra este link no navegador (vale por 2 horas): $link\n"
           . "Se você não fez essa solicitação, ignore este e-mail.";
    $html  = '<div style="font-family:Arial,sans-serif;max-width:480px">'
           . '<h2>DRAH</h2>'
           . '<p>Clique no botão abaixo para confirmar seu e-mail:</p>'
           . '<p><a href="' . $linkSeguro . '" style="display:inline-block;padding:14px 26px;background:#ff7f50;'
           . 'color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold">' . $botao . '</a></p>'
           . '<p style="color:#666;font-size:13px">O link vale por <strong>2 horas</strong>. Se o botão não funcionar, '
           . 'copie e cole este endereço no navegador:<br><span style="word-break:break-all">' . $linkSeguro . '</span></p>'
           . '<p style="color:#666;font-size:13px">Se você não fez essa solicitação, ignore este e-mail.</p></div>';

    if (!enviar_email($email, $assunto, $html, $texto)) {
        return 'falha';
    }
    $_SESSION['link_envio'][$chave] = time();
    return 'ok';
}
