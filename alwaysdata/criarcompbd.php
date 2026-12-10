<?php
require_once __DIR__ . "/config.php";

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: catalogo.php");
    exit();
}

$conn = $conexao;

$nome = $_POST['nome'] ?? '';
$descricao = $_POST['descricao'] ?? '';
$quantidade = $_POST['quantidade'] ?? '';
$categoria = $_POST['categoria'] ?? '';

// imagem
$imagem = $_FILES['imagem']['name'] ?? '';

if (!is_dir("componentes")) {
    mkdir("componentes");
}

$caminho = "componentes/" . $imagem;

move_uploaded_file($_FILES['imagem']['tmp_name'], $caminho);

// validação simples
if ($nome && $descricao && $quantidade) {

   $sql = "INSERT INTO COMPONENTE
(nome, descricao, quantidade, categoria, imagem)
VALUES 
('$nome', '$descricao', '$quantidade', '$categoria', '$imagem')";

    if ($conn->query($sql)) {
        echo "Componente cadastrado com sucesso!";
         header("Location: painel_componentes.php");
    exit();
    } else {
        echo "Erro no banco: " . $conn->error;
    }

} else {
    echo "Preencha todos os campos!";
}

$conn->close();
?>
