<?php
// Configurações de e-mail do DRAH (envio pelo Gmail).

define('SMTP_HOST',   'smtp.gmail.com');
define('SMTP_PORT',   587);
define('SMTP_SECURE', 'tls');
define('SMTP_USER',   'suporte.drah@gmail.com');

// SENHA DE APP do Gmail (16 letras, tipo "abcd efgh ijkl mnop"). NÃO é a senha normal do e-mail.
// Se der "Could not authenticate", é quase sempre porque aqui está a senha normal.
define('SMTP_PASS',   'nulg gdda ybso bzvq');

define('MAIL_FROM',      'suporte.drah@gmail.com');
define('MAIL_FROM_NAME', 'DRAH');

// OPCIONAL: endereço do site para montar o link do e-mail. Se não definir, o sistema descobre sozinho.
// define('SITE_URL', 'https://seusite.alwaysdata.net');
