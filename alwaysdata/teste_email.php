<?php
// ARQUIVO TEMPORÁRIO DE DIAGNÓSTICO. Apague do servidor logo depois de testar.
// Preencha o destino abaixo, abra no navegador e leia o resultado.
$destino = 'suporte.drah@gmail.com';

require_once __DIR__ . '/config_email.php';
header('Content-Type: text/plain; charset=utf-8');

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} elseif (is_file(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';
} else {
    exit("PHPMailer NÃO encontrado (esperado em vendor/ ou PHPMailer/src/).\n");
}

echo "Host: " . SMTP_HOST . " | Porta: " . SMTP_PORT . " | Seg.: " . SMTP_SECURE . "\n";
echo "Usuário: " . SMTP_USER . " | De: " . MAIL_FROM . "\n\n";

try {
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->SMTPDebug   = 2;
    $mail->Debugoutput = function ($str) { echo $str . "\n"; };
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_SECURE === 'ssl'
        ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port    = SMTP_PORT;
    $mail->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    $mail->addAddress($destino);
    $mail->Subject = 'Teste DRAH';
    $mail->Body    = 'Se você recebeu este e-mail, o envio está funcionando.';
    $mail->send();
    echo "\n>>> ENVIADO com sucesso pelo servidor SMTP. Se não chegou, olhe o spam.\n";
} catch (\Throwable $e) {
    echo "\n>>> FALHOU: " . $e->getMessage() . "\n";
}
