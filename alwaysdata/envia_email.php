<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Se você usa Composer, mantenha a linha abaixo:
require_once __DIR__ . '/vendor/autoload.php';

// Se você baixou o PHPMailer manualmente (sem Composer), comente a linha de cima
// e descomente as 3 linhas abaixo ajustando o nome da pasta se necessário:
// require_once __DIR__ . '/PHPMailer/src/Exception.php';
// require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
// require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function enviarCodigoEmail($destinatario, $codigo) {
    $mail = new PHPMailer(true);

    try {
        // Configurações do servidor SMTP (Gmail)
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'suporte.drah@gmail.com';
        $mail->Password   = 'nulg gdda ybso bzvq'; // Senha de app de 16 letras do Google
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        // Remetente e destinatário
        $mail->setFrom('suporte.drah@gmail.com', 'DRAH');
        $mail->addAddress($destinatario);

        // Troque para logo_branco.png se preferir mais contraste no fundo #006d77
        $caminhoLogo = __DIR__ . '/imagens/logo_laranja.png';
        if (file_exists($caminhoLogo)) {
            $mail->addEmbeddedImage($caminhoLogo, 'logo_drah');
            $blocoLogo = '<img src="cid:logo_drah" alt="Logo DRAH" width="140" style="display:block; margin:0 auto; max-width:140px; height:auto; border:0;">';
        } else {
            $blocoLogo = '<span style="font-size:24px; font-weight:bold; color:#ffffff; letter-spacing:2px;">DRAH</span>';
        }

        $codigoSeguro = htmlspecialchars((string)$codigo, ENT_QUOTES, 'UTF-8');

        // Conteúdo do e-mail
        $mail->isHTML(true);
        $mail->Subject = 'Código de Verificação de Conta | DRAH';

        $mail->Body = '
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
          <td align="center" bgcolor="#ffffff" style="background-color:#ffffff; padding:30px 24px; text-align:center;">
            <h2 style="margin:0 0 14px 0; font-size:22px; font-weight:bold; color:#006d77; text-align:center;">
              Código de Verificação de Conta
            </h2>

            <p style="margin:0 0 22px 0; font-size:15px; line-height:22px; color:#333333; text-align:center;">
              Use o código de 4 dígitos abaixo para continuar a operação no sistema:
            </p>

            <table cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 22px auto;">
              <tr>
                <td align="center" bgcolor="#e5fffa" style="background-color:#e5fffa; border:2px solid #00c2c7; border-radius:10px; padding:16px 32px; text-align:center;">
                  <span style="font-size:34px; font-weight:bold; letter-spacing:8px; color:#006d77;">' . $codigoSeguro . '</span>
                </td>
              </tr>
            </table>

            <p style="margin:0; font-size:13px; line-height:20px; color:#666666; text-align:center;">
              Se você não solicitou este código, pode ignorar este e-mail com segurança.
            </p>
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
              Contato: suporte.drah@gmail.com
            </p>
          </td>
        </tr>

      </table>
    </td>
  </tr>
</table>';

        $mail->AltBody = "Código de Verificação de Conta - DRAH\n\n"
            . "Use o código de 4 dígitos abaixo para continuar a operação no sistema: {$codigo}\n\n"
            . "Laboratório de Hardware - Sistema de Devolução e Reserva de Aparelhos de Hardware\n"
            . "Contato: suporte.drah@gmail.com";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Erro ao enviar e-mail DRAH: {$mail->ErrorInfo}");
        return false;
    }
}