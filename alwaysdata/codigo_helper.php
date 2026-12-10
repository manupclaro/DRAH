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

// Procura a logo do DRAH para anexar no cabeçalho do e-mail (prioriza logo branca no fundo #006d77)
function caminho_logo_email(): ?string
{
    $opcoes = [
        __DIR__ . '/imagens/logo_branco.png',
        __DIR__ . '/imagens/logo_laranja.png',
    ];
    foreach ($opcoes as $arquivo) {
        if (is_file($arquivo)) {
            return $arquivo;
        }
    }
    return null;
}

// Monta o layout padrão dos e-mails do DRAH (centralizado + paleta ADM)
function montar_html_email(string $titulo, string $conteudoHtml): string
{
    $tituloSeguro = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
    $blocoLogo = caminho_logo_email() !== null
        ? '<img src="cid:logo_drah" alt="Logo DRAH" width="140" style="display:block; margin:0 auto; max-width:140px; height:auto; border:0;">'
        : '<span style="font-size:24px; font-weight:bold; color:#ffffff; letter-spacing:2px;">DRAH</span>';

    return '
<table width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#b7edea" style="width:100%; background-color:#b7edea; margin:0; padding:28px 12px; font-family:Arial, Helvetica, sans-serif;">
  <tr>
    <td align="center" style="text-align:center;">
      <table width="520" cellpadding="0" cellspacing="0" border="0" align="center" bgcolor="#ffffff" style="width:100%; max-width:520px; margin:0 auto; background-color:#ffffff; border:2px solid #006d77; border-radius:12px;">

        <tr>
          <td align="center" bgcolor="#006d77" style="background-color:#006d77; padding:24px 20px; text-align:center;">
            ' . $blocoLogo . '
          </td>
        </tr>

        <tr>
          <td align="center" bgcolor="#ffffff" style="background-color:#ffffff; padding:30px 24px; text-align:center; color:#333333;">
            <h2 style="margin:0 0 14px 0; font-size:22px; font-weight:bold; color:#006d77; text-align:center;">
              ' . $tituloSeguro . '
            </h2>
            ' . $conteudoHtml . '
          </td>
        </tr>

        <tr>
          <td align="center" bgcolor="#f2fbfa" style="background-color:#f2fbfa; border-top:1px solid #cceeea; padding:18px 20px; text-align:center;">
            <p style="margin:0 0 4px 0; font-size:13px; font-weight:bold; color:#006d77; text-align:center;">
              Laboratório de Hardware
            </p>
            <p style="margin:0 0 4px 0; font-size:12px; color:#555555; text-align:center;">
              Sistema de Devolução e Reserva de Aparelhos de Hardware
            </p>
            <p style="margin:0; font-size:12px; color:#666666; text-align:center;">
              Contato: ' . htmlspecialchars(MAIL_FROM, ENT_QUOTES, 'UTF-8') . '
            </p>
          </td>
        </tr>

      </table>
    </td>
  </tr>
</table>';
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

        if (str_contains($html, 'cid:logo_drah')) {
            $logo = caminho_logo_email();
            if ($logo !== null) {
                $mail->addEmbeddedImage($logo, 'logo_drah');
            }
        }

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

    $conteudo = '
            <p style="margin:0 0 22px 0; font-size:15px; line-height:22px; color:#333333; text-align:center;">
              Use o código de 6 dígitos abaixo para continuar a operação no sistema:
            </p>

            <table cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 22px auto;">
              <tr>
                <td align="center" bgcolor="#e5fffa" style="background-color:#e5fffa; border:2px solid #00c2c7; border-radius:10px; padding:16px 32px; text-align:center;">
                  <span style="font-size:34px; font-weight:bold; letter-spacing:8px; color:#006d77;">' . htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8') . '</span>
                </td>
              </tr>
            </table>

            <p style="margin:0 0 10px 0; font-size:14px; line-height:20px; color:#444444; text-align:center;">
              Ele vale por <strong style="color:#006d77;">2 horas</strong> e só pode ser usado <strong style="color:#006d77;">uma vez</strong>.
            </p>

            <p style="margin:0; font-size:13px; line-height:20px; color:#666666; text-align:center;">
              Se você não solicitou este código, ignore este e-mail com segurança.
            </p>';

    $html = montar_html_email('Código de Verificação', $conteudo);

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

    $linkSeguro = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
    $botao      = htmlspecialchars($textoBotao, ENT_QUOTES, 'UTF-8');
    $texto = "$textoBotao: abra este link no navegador (vale por 2 horas): $link\n"
           . "Se você não fez essa solicitação, ignore este e-mail.";

    $conteudo = '
            <p style="margin:0 0 22px 0; font-size:15px; line-height:22px; color:#333333; text-align:center;">
              Clique no botão abaixo para confirmar seu e-mail:
            </p>

            <table cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 24px auto;">
              <tr>
                <td align="center" bgcolor="#006d77" style="background-color:#006d77; border:2px solid #00c2c7; border-radius:8px; text-align:center;">
                  <a href="' . $linkSeguro . '" style="display:inline-block; padding:14px 28px; color:#ffffff; font-size:15px; font-weight:bold; text-decoration:none;">
                    ' . $botao . '
                  </a>
                </td>
              </tr>
            </table>

            <p style="margin:0 0 12px 0; font-size:13px; line-height:20px; color:#555555; text-align:center;">
              O link vale por <strong style="color:#006d77;">2 horas</strong>. Se o botão não funcionar, copie e cole este endereço no navegador:<br>
              <a href="' . $linkSeguro . '" style="color:#006d77; word-break:break-all; text-decoration:underline;">' . $linkSeguro . '</a>
            </p>

            <p style="margin:0; font-size:13px; line-height:20px; color:#666666; text-align:center;">
              Se você não fez essa solicitação, ignore este e-mail com segurança.
            </p>';

    $html = montar_html_email('Confirmação de E-mail', $conteudo);

    if (!enviar_email($email, $assunto, $html, $texto)) {
        return 'falha';
    }
    $_SESSION['link_envio'][$chave] = time();
    return 'ok';
}