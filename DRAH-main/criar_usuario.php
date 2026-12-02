<?php
require_once __DIR__ . "/config.php";

$nome     = trim($_POST['nome']     ?? "");
$email    = trim($_POST['email']    ?? "");
$cpf      = preg_replace('/\D/', '', $_POST['cpf']      ?? ""); // salva só números
$telefone = preg_replace('/\D/', '', $_POST['telefone']  ?? ""); // salva só números
$senha    = $_POST['senha']    ?? "";
$confirmarSenha = $_POST['confirmarSenha'] ?? "";
$codigoadm = trim($_POST['codigoadm'] ?? "");
$tipo_cadastro = $_POST['tipo_cadastro'] ?? "padrao";

$tipo = 0; // usuário padrão
$erro = "";

// ─── Função para reexibir o formulário certo com o erro ─────────────────────
function abortarComErro($erro, $tipo_cadastro) {
    if ($tipo_cadastro === "adm") {
        include "cadastro_adm.php";
    } else {
        include "cadastro.php";
    }
    exit;
}

if (empty($nome) || empty($email) || empty($telefone) || empty($cpf) || empty($senha) || empty($confirmarSenha)) {
    $erro = "Preencha todos os campos!";
    abortarComErro($erro, $tipo_cadastro);
}

// ─── Confirmação de senha ────────────────────────────────────────────────────
if ($senha !== $confirmarSenha) {
    $erro = "As senhas não coincidem!";
    abortarComErro($erro, $tipo_cadastro);
}

// ─── Restrição de domínio de e-mail (IFFar e subdomínios, ex: aluno.iffar.edu.br) ───
if (!preg_match('/^[A-Za-z0-9._%+-]+@([A-Za-z0-9-]+\.)*(iffar|iffarroupilha)\.edu\.br$/i', $email)) {
    $erro = "Use um e-mail institucional válido que termine com iffar.edu.br ou iffarroupilha.edu.br";
    abortarComErro($erro, $tipo_cadastro);
}

// ─── CPF ou e-mail já cadastrado (ANTES de qualquer outra coisa) ─────────────
$stmtDup = $conexao->prepare("SELECT CPF FROM USUARIO WHERE CPF = ? OR EMAIL = ?");
$stmtDup->bind_param("ss", $cpf, $email);
$stmtDup->execute();
$resultDup = $stmtDup->get_result();

if ($resultDup->num_rows > 0) {
    $linhaDup = $resultDup->fetch_assoc();
    $stmtDup->close();

    $erro = ($linhaDup['CPF'] === $cpf)
        ? "Este CPF já está cadastrado!"
        : "Este e-mail já está cadastrado!";

    abortarComErro($erro, $tipo_cadastro);
}
$stmtDup->close();

// ─── Validação do código de administrador (SÓ valida; consome depois do cadastro) ───
if ($tipo_cadastro === "adm" && !empty($codigoadm)) {

    $stmt = $conexao->prepare("SELECT * FROM CODIGO_ADM WHERE CODIGO = ? AND USADO = 0");
    $stmt->bind_param("s", $codigoadm);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $tipo = 1; // vira admin
    } else {
        $erro = "Código de administrador inválido ou já utilizado!";
        abortarComErro($erro, $tipo_cadastro);
    }
    $stmt->close();
}

$senha_encriptada = password_hash($senha, PASSWORD_DEFAULT);

// ─── Cadastro + consumo do código ADM na mesma transação ─────────────────────
try {

    $conexao->begin_transaction();

    $stmt = $conexao->prepare("INSERT INTO USUARIO (nome, email, telefone, cpf, senha, tipousua) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssi", $nome, $email, $telefone, $cpf, $senha_encriptada, $tipo);
    $stmt->execute();
    $stmt->close();

    // marca o código como usado só se o cadastro deu certo
    if ($tipo === 1) {
        $stmtUpdate = $conexao->prepare("UPDATE CODIGO_ADM SET USADO = 1 WHERE CODIGO = ? AND USADO = 0");
        $stmtUpdate->bind_param("s", $codigoadm);
        $stmtUpdate->execute();

        if ($stmtUpdate->affected_rows !== 1) {
            // alguém usou o mesmo código no meio tempo
            throw new Exception("codigo_usado");
        }
        $stmtUpdate->close();
    }

    $conexao->commit();

    header("Location: login.php");
    exit;

} catch (Throwable $e) {

    $conexao->rollback();

    if ($e->getMessage() === "codigo_usado") {
        $erro = "Código de administrador inválido ou já utilizado!";
    } elseif ($e instanceof mysqli_sql_exception && $e->getCode() == 1062) {
        $erro = "CPF ou e-mail já cadastrado!";
    } else {
        $erro = "Erro inesperado no cadastro!";
    }

    abortarComErro($erro, $tipo_cadastro);
}
?>
