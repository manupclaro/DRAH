<?php
require_once __DIR__ . "/config.php";

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: index_padrao.php");
    exit();
}

$codigo = bin2hex(random_bytes(4)); 

$stmt = $conexao->prepare("INSERT INTO CODIGO_ADM (CODIGO) VALUES (?)");
$stmt->bind_param("s", $codigo);
$stmt->execute();

/*mail($email, "Seu código de admin", "Código: $codigo"); PRECISA ADD EXTENSAO*/
echo $codigo;
?>