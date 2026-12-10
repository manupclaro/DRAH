<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/codigo_helper.php";

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: catalogo.php");
    exit();
}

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
if ($tipo_cadastro === "adm") {

    if (empty($codigoadm)) {
        abortarComErro("Informe o código de administrador!", $tipo_cadastro);
    }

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

// ─── Ainda NÃO grava no banco: envia um link de confirmação por e-mail ──────
// A conta só é criada em verificar_email.php, quando a pessoa confirma pelo link.
iniciar_sessao();

$_SESSION['cadastro_pendente'] = [
    'nome'      => $nome,
    'email'     => $email,
    'telefone'  => $telefone,
    'cpf'       => $cpf,
    'senha'     => $senha_encriptada,
    'tipo'      => $tipo,
    'codigoadm' => ($tipo === 1 ? $codigoadm : ''),
];
$resultado = enviar_link('cadastro', $email, [
    'nome'      => $nome,
    'telefone'  => $telefone,
    'cpf'       => $cpf,
    'senha'     => $senha_encriptada,
    'nivel'     => $tipo,
    'codigoadm' => ($tipo === 1 ? $codigoadm : ''),
], 'Confirme seu e-mail - DRAH', 'Confirmar meu e-mail');

if ($resultado !== 'ok') {
    unset($_SESSION['cadastro_pendente']);
    $msg = ($resultado === 'aguarde')
        ? "Aguarde 1 minuto para enviar outro link de confirmação."
        : "Não foi possível enviar o e-mail de confirmação. Motivo: " . erro_email();
    abortarComErro($msg, $tipo_cadastro);
}

header("Location: confirmar_email.php");
exit;
?>
