<?php
require_once __DIR__ . "/config.php";

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: index_padrao.php");
    exit();
}

$sql = "
SELECT
    U.NOME,
    U.CPF,
    U.EMAIL,
    U.TELEFONE
 
FROM USUARIO U

WHERE U.TIPOUSUA = 1
ORDER BY U.NOME
";

$resultado = $conexao->query($sql);
?>
