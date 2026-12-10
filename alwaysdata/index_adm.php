<?php
session_start();
require_once __DIR__ . "/config.php";

if (!defined('ESTOQUE_BAIXO')) { define('ESTOQUE_BAIXO', 3); } // avisa quando restam ESTOQUE_BAIXO unidades ou menos

if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: login.php");
    exit();
}

$mensagem = "";
$bloqueadoAdd = false;

if (isset($_POST['adicionar'])) {
    $stmtStatus = $conexao->prepare("SELECT STATUS FROM COMPONENTE WHERE IDCOMP = ?");
    $idCompCheck = (int)($_POST['idcomp'] ?? 0);
    $stmtStatus->bind_param("i", $idCompCheck);
    $stmtStatus->execute();
    $compRow = $stmtStatus->get_result()->fetch_assoc();
    $stmtStatus->close();

    if (!$compRow || $compRow['STATUS'] === 'DESATIVADO') {
        $bloqueadoAdd = true;
        $mensagem = "Este componente está desativado e não pode ser adicionado ao carrinho.";
    }
}

if (isset($_POST['adicionar']) && !$bloqueadoAdd) {
    $idComp = $_POST['idcomp'];
    $idUser = $_SESSION['iduser'];

    $sqlVerifica = "SELECT * FROM CARRINHO
    WHERE IDUSER = ?
    AND IDCOMP = ?";

    $stmtVerifica = $conexao->prepare($sqlVerifica);
    $stmtVerifica->bind_param("ii", $idUser, $idComp);
    $stmtVerifica->execute();

    $resultVerifica = $stmtVerifica->get_result();

    if ($resultVerifica->num_rows > 0) {
        $sql = "UPDATE CARRINHO
        SET QUANTIDADE = QUANTIDADE + 1
        WHERE IDUSER = ?
        AND IDCOMP = ?";

        $stmt = $conexao->prepare($sql);
        $stmt->bind_param("ii", $idUser, $idComp);
        $stmt->execute();
    } else {
        $sql = "INSERT INTO CARRINHO(IDUSER, IDCOMP, QUANTIDADE)
        VALUES (?, ?, 1)";

        $stmt = $conexao->prepare($sql);
        $stmt->bind_param("ii", $idUser, $idComp);
        $stmt->execute();
    }

    $mensagem = "Produto adicionado ao carrinho com sucesso!";
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Início | DRAH</title>

<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    html {
        min-height: 100%;
    }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: #b7edea;
        color: #333;
        min-height: 100vh;
        padding-top: 80px;
        display: flex;
        flex-direction: column;
    }

    /* HEADER */
    header {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        min-height: 80px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 32px;
        background: #006d77;
        z-index: 1000;
        gap: 20px;
    }

    .logo {
        display: flex;
        align-items: center;
        flex-shrink: 0;
    }  

    .logo img {
        height: 50px;
        width: auto;
        max-width: 100%;
        display: block;
    }

    .menu-superior {
        display: flex;
        gap: 12px;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;
    }

    .menu-superior a {
        background: #00c2c7;
        color: white;
        border: none;
        padding: 10px 18px;
        border-radius: 20px;
        font-size: 14px;
        font-weight: 600;
        text-decoration: none !important;
        white-space: nowrap;
    }

    .menu-superior a:hover {
        background: #006d77;
    }

    /* BOTÃO MENU MOBILE */
    .menu-toggle {
        display: none;
        background: transparent;
        border: none;
        color: white;
        font-size: 30px;
        cursor: pointer;
    }

    /* LAYOUT PRINCIPAL */
    .main-container {
        display: flex;
        flex: 1;
        width: 100%;
        max-width: none;
        margin: 0;
        gap: 30px;
        padding: 0 30px 0 0;
        align-items: stretch;
    }

    .notificacao {
    position: fixed;
    top: 100px;
    right: 30px;
    background: #006d77;
    color: white;
    padding: 18px 25px;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    z-index: 2000;
    animation: aparecer 0.4s ease;
}

@keyframes aparecer {
    from {
        opacity: 0;
        transform: translateX(50px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

    /* SIDEBAR */
    .sidebar {
        position: static;
        width: 260px;
        min-width: 260px;
        height: auto;
        align-self: stretch;
        background: white;
        border-right: 2px solid #006d77;
        padding: 20px;
        display: flex;
        flex-direction: column;
        flex-shrink: 0;
        overflow: visible;
    }

    .sidebar h2 {
        font-size: 22px;
        margin-bottom: 25px;
        color: #006d77;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 10px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .category-list {
        list-style: none;
    }

    .category-list li {
        margin-bottom: 12px;
    }

    .category-list a {
        color: #333;
        text-decoration: none;
        font-size: 16px;
        font-weight: 500;
        padding: 12px 18px;
        border-radius: 8px;
        display: block;
        background: #E5FFFA;
        border: 2px solid #b7edea;
    }

    .category-list a:hover {
        background: #00c2c7;
        border: 2px solid #00c2c7;
        color: white;
    }

    /* ÁREA DE CONTEÚDO */
    .content {
        flex: 1;
        min-width: 0;
        width: 100%;
        padding-top: 20px;
        padding-bottom: 20px;
    }

    /* SEARCH BAR */
    .search-container {
        background: white;
        padding: 25px;
        border-radius: 14px;
        margin-bottom: 30px;
        border: 2px solid #006d77;
    }

    .search-box {
        display: flex;
        gap: 15px;
    }

    .search-box input {
        flex: 1;
        padding: 16px 25px;
        border: 2px solid #b7edea;
        border-radius: 25px;
        font-size: 16px;
        background: #E5FFFA;
        color: #333;
    }

    .search-box input::placeholder {
        color: #999;
    }

    .search-box input:focus {
        outline: none;
        border-color: #00c2c7;
        background: #E5FFFA;
    }

    .search-box button {
        padding: 16px 35px;
        background: #00c2c7;
        color: white;
        border: 2px solid #00c2c7;
        border-radius: 25px;
        font-size: 16px;
        font-weight: 700;
        cursor: pointer;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .search-box button:hover {
        background: #006d77;
        border-color: #006d77;
    }

    /* GRID DE PRODUTOS */
    .comp-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 25px;
        width: 100%;
        min-width: 0;
    }

    .comp-image {
        width: 100%;
        height: 220px;
        background: linear-gradient(135deg, #b7edea 0%, #00c2c7 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 60px;
        position: relative;
        overflow: hidden;
    }

    .comp-image-horizontal {
        width: 150px;
        height: 150px;
        border-radius: 12px;
        background: linear-gradient(135deg, #b7edea, #00c2c7);
        font-size: 70px;
        display: flex;
        align-items: center;
        justify-content: center;
        position: relative;
        color: white;
    }

    .comp-badge {
        position: absolute;
        top: 10px;
        right: 10px;
        background: #00c2c7;
        color: white;
        width: 35px;
        height: 35px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        font-weight: bold;
        z-index: 10;
        border: none;
        cursor: pointer;
    }

    .comp-content {
        padding: 25px;
    }

    .comp-content-horizontal {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    .comp-category {
        background: #b7edea;
        padding: 5px 12px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 700;
        width: fit-content;
        margin-bottom: 8px;
    }

    .comp-title {
        font-size: 20px;
        font-weight: 700;
        color: #333;
        margin-bottom: 10px;
        line-height: 1.3;
    }

    .comp-description {
        font-size: 14px;
        color: #999;
        margin-bottom: 12px;
    }

    .comp-meta {
        display: flex;
        justify-content: space-between;
        padding-top: 12px;
        border-top: 2px solid #b7edea;
        margin-bottom: 14px;
        margin-top: 14px;
    }

    /* BOTÕES */
    .comp-actions {
        display: flex;
        gap: 12px;
    }

    .comp-actions-horizontal {
        display: flex;
        gap: 12px;
    }

    .btn {
        flex: 1;
        padding: 14px;
        border: 2px solid #00c2c7;
        border-radius: 25px;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .card {
        width: 100%;
        height: 170px;            
        background: white;
        display: flex;
        align-items: center;
        gap: 25px;
        padding: 20px;
        border-radius: 14px;
        margin-bottom: 25px;
    }
    .card img {
        height: 100%; 
        width: auto;
        border-radius: 12px;
        object-fit: cover;
    }
    .card .texto {
        flex: 1;     
    }
    .card .texto h3 {
        margin: 0 0 8px 0;
        font-size: 22px;
    }
    .card .texto p {
        margin: 0 0 12px 0;
        font-size: 15px;
        color: #333;
    }


    .horizontal-card {
        width: 100%;
        display: flex;
        flex-direction: row;
        padding: 20px;
        gap: 25px;
        background: white;
        border-radius: 14px;
        border: 2px solid #00c2c7;
        height: 220px;
        overflow: hidden;
        position: relative;
    }

    .horizontal-card .product-badge {
        position: absolute;
        top: 10px;
        right: 10px;
        width: 32px;
        height: 32px;
        background: #00c2c7;
        color: white;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        font-weight: bold;
        z-index: 10;
        cursor: pointer;
    }
    .comp-image-horizontal img {
    width: 100%;
    height: 100%;
    object-fit: contain; /* ou cover se quiser cortar */
    border-radius: 12px;
}

    /* PAGINAÇÃO */
    .paginacao {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 10px;
        margin: 35px 0;
        flex-wrap: wrap;
    }

    .paginacao a {
        display: flex;
        justify-content: center;
        align-items: center;
        min-width: 42px;
        height: 42px;
        padding: 0 14px;
        background: white;
        color: #006d77;
        border: 2px solid #b7edea;
        border-radius: 10px;
        text-decoration: none;
        font-weight: bold;
    }

    .paginacao a:hover {
        background: #00c2c7;
        color: white;
        border-color: #00c2c7;
    }

    .paginacao span.ativa {
        display: flex;
        justify-content: center;
        align-items: center;
        min-width: 42px;
        height: 42px;
        padding: 0 14px;
        background: #006d77;
        color: white;
        border: 2px solid #006d77;
        border-radius: 10px;
        font-weight: bold;
    }

    .paginacao .desativado {
        opacity: 0.4;
        pointer-events: none;
    }

    /* RODAPÉ */
    footer {
        bottom: 15px;
        font-size: 12px;
        color: #666;
        text-align: center;
        margin-top: 25px;
        margin-bottom: 25px;
        position: absolute;
        margin-left: 30%;
    }

    /* IMAGEM CLICÁVEL */
    .imagem-produto {
        cursor: pointer;
        transition: transform 0.3s;
    }

    .imagem-produto:hover {
        transform: scale(1.05);
    }

    /* FUNDO DO POPUP */
    .modal-detalhes {
        display: none;
        position: fixed;
        z-index: 3000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.65);
        justify-content: center;
        align-items: center;
    }

    /* CAIXA DO POPUP */
    .modal-conteudo {
        background: white;
        width: 90%;
        max-width: 750px;
        padding: 30px;
        border-radius: 18px;
        display: flex;
        gap: 30px;
        position: relative;
        align-items: center;
        animation: abrirModal 0.3s ease;
    }

    @keyframes abrirModal {
        from {
            opacity: 0;
            transform: scale(0.8);
        }
        to {
            opacity: 1;
            transform: scale(1);
        }
    }

    /* IMAGEM GRANDE */
    .modal-imagem {
        width: 280px;
        height: 280px;
        object-fit: contain;
        border-radius: 12px;
        background: #E5FFFA;
    }

    /* INFORMAÇÕES */
    .modal-informacoes {
        flex: 1;
    }

    .modal-informacoes h2 {
        color: #006d77;
        font-size: 25px;
        margin-bottom: 15px;
    }

    .modal-informacoes p {
        margin-bottom: 15px;
        font-size: 16px;
        color: #444;
        line-height: 1.5;
    }

    /* BOTÃO FECHAR */
    .fechar-modal {
        position: absolute;
        top: 12px;
        right: 18px;
        font-size: 30px;
        color: #006d77;
        cursor: pointer;
        border: none;
        background: none;
    }

    .fechar-modal:hover {
        color: #00c2c7;
    }

        /* COMPONENTE DESATIVADO */
    .tag-desativado {
        display: inline-block;
        background: #f8d7da;
        color: #721c24;
        font-size: 12px;
        font-weight: bold;
        padding: 4px 10px;
        border-radius: 15px;
        margin-left: 8px;
        vertical-align: middle;
    }
    .comp-card.comp-desativado { opacity: 0.7; }
    .comp-badge:disabled { opacity: 0.4; cursor: not-allowed; }

    /* ESTOQUE QUASE ACABANDO */
    .tag-estoque-baixo {
        display: inline-block;
        background: #fff3cd;
        color: #856404;
        border: 1px solid #ffc107;
        font-size: 12px;
        font-weight: bold;
        padding: 3px 10px;
        border-radius: 15px;
        margin-left: 8px;
        vertical-align: middle;
    }
    .estoque-baixo { color: #b45309; font-weight: bold; }

    /*RODAPÉ*/
    footer {
        width: 100%;
        min-height: 55px;
        background: #006d77;
        color: white;
        display: flex;
        justify-content: center;
        align-items: center;
        text-align: center;
        padding: 15px 20px;
        font-size: 14px;
        font-weight: 500;
        flex-shrink: 0;
    }
    footer p {
        margin: 0;
    }

/* RESPONSIVIDADE */
@media (max-width: 1200px) {
    .main-container {
        flex-direction: column;
        padding: 20px;
        gap: 20px;
    }

    .sidebar {
        position: static;
        width: 100%;
        min-width: 0;
        height: auto;
        border-radius: 12px;
    }

    .category-list {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }

    .category-list li {
        margin-bottom: 0;
    }

    .comp-grid {
        grid-template-columns: 1fr;
    }
}

/* TABLETS */
@media (max-width: 950px) {
    header {
        padding: 10px 20px;
    }

    .logo img {
        height: 43px;
    }

    .menu-superior {
        gap: 7px;
    }

    .menu-superior a {
        padding: 9px 12px;
        font-size: 12px;
    }
}

/* CELULARES */
@media (max-width: 650px) {
    .modal-conteudo {
        flex-direction: column;
        max-height: 90vh;
        overflow-y: auto;
    }

    .modal-imagem {
        width: 200px;
        height: 200px;
    }
}
@media (max-width: 650px) {
    /* CABEÇALHO */
    header {
        height: 70px;
        min-height: 70px;
        padding: 10px 15px;
    }

    body {
        padding-top: 70px;
    }

    .logo img {
        height: 42px;
    }

    .menu-toggle {
        display: block;
    }

    .menu-superior {
        display: none;
        position: absolute;
        top: 70px;
        left: 0;
        width: 100%;
        background: #006d77;
        padding: 15px;
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
        box-shadow: 0 5px 10px rgba(0,0,0,0.2);
    }

    .menu-superior.ativo {
        display: flex;
    }

    .menu-superior a {
        width: 100%;
        text-align: center;
        padding: 12px;
        font-size: 14px;
    }

    /* CONTEÚDO PRINCIPAL */
    .main-container {
        padding: 12px;
        gap: 15px;
    }

    /* CATEGORIAS */
    .sidebar {
        padding: 15px;
    }

    .sidebar h2 {
        font-size: 18px;
        margin-bottom: 15px;
    }

    .category-list {
        gap: 8px;
    }

    .category-list a {
        font-size: 13px;
        padding: 9px 12px;
    }

    /* PESQUISA */
    .search-container {
        padding: 15px;
        margin-bottom: 20px;
    }

    .search-box {
        flex-direction: column;
        gap: 10px;
    }

    .search-box input,
    .search-box button {
        width: 100%;
        padding: 13px;
        font-size: 14px;
    }

    /* CARDS DOS COMPONENTES */
    .horizontal-card {
        height: auto;
        min-height: 0;
        flex-direction: column;
        padding: 15px;
        gap: 15px;
    }

    .comp-image-horizontal {
        width: 100%;
        height: 180px;
    }

    .comp-content-horizontal {
        width: 100%;
    }

    .comp-title {
        font-size: 18px;
    }

    .comp-description {
        font-size: 13px;
        overflow-wrap: anywhere;
    }

    .comp-meta {
        flex-direction: column;
        gap: 8px;
    }

    /* PAGINAÇÃO */
    .paginacao {
        gap: 6px;
    }

    .paginacao a,
    .paginacao span.ativa {
        min-width: 35px;
        height: 35px;
        padding: 0 9px;
        font-size: 13px;
    }

    /* MODAL */
    .modal-conteudo {
        width: 94%;
        padding: 20px;
        gap: 15px;
        flex-direction: column;
        max-height: 90vh;
        overflow-y: auto;
    }

    .modal-imagem {
        width: 160px;
        height: 160px;
        max-width: 100%;
    }

    .modal-informacoes h2 {
        font-size: 20px;
    }

    .modal-informacoes p {
        font-size: 14px;
    }
}

/* CELULARES MUITO PEQUENOS */
@media (max-width: 380px) {

    .main-container {
        padding: 8px;
    }

    .logo img {
        height: 35px;
    }

    .menu-superior a {
        padding: 8px 12px;
        font-size: 12px;
    }

    .category-list a {
        font-size: 12px;
    }

    .comp-image-horizontal {
        height: 140px;
    }
}
</style>
</head>
<body>
    <?php if (!empty($mensagem)) { ?>

    <div class="notificacao" id="notificacao">
        ✓ <?php echo $mensagem; ?>
    </div>

    <script>
        setTimeout(function() {
            let notificacao = document.getElementById("notificacao");

            if (notificacao) {
                notificacao.style.transition = "0.5s";
                notificacao.style.opacity = "0";

                setTimeout(function() {
                    notificacao.remove();
                }, 500);
            }
        }, 3000);
    </script>

<?php } ?>
    <!-- HEADER -->
    <header>
        <div class="logo">
        <a href="index_adm.php"><img src="imagens/logo_branco.png" alt="Devolução e Reserva de Aparelhos de Hardware"></a>
        </div>

        <button class="menu-toggle" id="menuToggle" aria-label="Abrir menu" aria-expanded="false" aria-controls="menuSuperior">☰</button>

        <nav class="menu-superior" id="menuSuperior">
            <a href="perfil_adm.php">Perfil</a>
            <a href="pedidos_adm.php">Meus Pedidos</a>
            <a href="carrinho_adm.php">Carrinho</a>
            <a href="paineladm.html">Painel ADM</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <!-- CONTAINER PRINCIPAL -->
    <div class="main-container">
        
        <!-- SIDEBAR -->
        <aside class="sidebar">
            <h2>Categorias</h2>
            <ul class="category-list">
                <li><a href="?categoria=">Todos</a></li>
                <li><a href="?categoria=Arduino">Arduino</a></li>
                <li><a href="?categoria=Atuadores">Atuadores</a></li>
                <li><a href="?categoria=Componentes eletrônicos">Componentes eletrônicos</a></li>
                <li><a href="?categoria=ESP32">ESP32</a></li>
                <li><a href="?categoria=Sensores">Sensores</a></li>
                <li><a href="?categoria=Shields">Shields</a></li>
                <li><a href="?categoria=Outros">Outros</a></li>
            </ul>
        </aside>

        <!-- CONTEÚDO -->
        <main class="content">
            <!-- PESQUISA -->
            <div class="search-container">
                <form method="GET" class="search-box">
                    <input 
                        type="text" 
                        name="busca" 
                        placeholder="Buscar componentes..." 
                        value="<?php echo isset($_GET['busca']) ? htmlspecialchars($_GET['busca']) : ''; ?>">

                    <!-- MANTÉM A CATEGORIA SELECIONADA -->
                    <input 
                        type="hidden" 
                        name="categoria" 
                        value="<?php echo isset($_GET['categoria']) ? htmlspecialchars($_GET['categoria']) : ''; ?>">

                    <button type="submit">Pesquisar</button>
                </form>
            </div>

            <!-- GRID -->
            <div class="comp-grid">
                <?php // RECEBE OS DADOS DA PESQUISA
                $busca = $_GET['busca'] ?? '';
                $categoria = $_GET['categoria'] ?? '';

                // PAGINAÇÃO
                $porPagina = 20;
                $pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;

                // CONSULTA BANCO DE DADOS
                $sql = "SELECT * FROM COMPONENTE WHERE 1=1";

                $parametros = [];
                $tipos = "";

                // FILTRO DE PESQUISA
                if (!empty($busca)) {
                    $sql .= " AND (NOME LIKE ? OR DESCRICAO LIKE ?)";

                    $parametros[] = "%$busca%";
                    $parametros[] = "%$busca%";
                    $tipos .= "ss";
                }

                // FILTRO DE CATEGORIA
                if (!empty($categoria)) {
                    $sql .= " AND CATEGORIA = ?";
                    $parametros[] = $categoria;
                    $tipos .= "s";
                }

                // CONTA OS REGISTROS
                $sqlTotal = "SELECT COUNT(*) AS total FROM COMPONENTE WHERE 1=1";
                $sqlTotal .= substr($sql, strlen("SELECT * FROM COMPONENTE WHERE 1=1"));
                $stmtTotal = $conexao->prepare($sqlTotal);

                if (!empty($parametros)) {
                    $stmtTotal->bind_param($tipos, ...$parametros);
                }

                $stmtTotal->execute();
                $totalRegistros = (int)$stmtTotal->get_result()->fetch_assoc()['total'];
                $totalPaginas = max(1, ceil($totalRegistros / $porPagina));

                // CORRIGE A PÁGINA
                $pagina = min($pagina, $totalPaginas);
                $offset = ($pagina - 1) * $porPagina;

                // CONSULTA COM LIMITE
                $sql .= " ORDER BY IDCOMP DESC LIMIT ? OFFSET ?";

                $parametrosDados = $parametros;
                $tiposDados = $tipos . "ii";

                $parametrosDados[] = $porPagina;
                $parametrosDados[] = $offset;

                $stmt = $conexao->prepare($sql);
                $stmt->bind_param($tiposDados, ...$parametrosDados);
                $stmt->execute();

                $result = $stmt->get_result();

                // EXIBE OS COMPONENTES
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc())
                    { ?>
                
                <div class="comp-card horizontal-card <?php echo (($row['STATUS'] ?? 'ATIVO') === 'DESATIVADO') ? 'comp-desativado' : ''; ?>">
                    <?php if (($row['STATUS'] ?? 'ATIVO') === 'DESATIVADO') { ?>
                    <button type="button" class="comp-badge" disabled title="Componente desativado">+</button>
                    <?php } else { ?>
                    <form method="POST">
                        <input type="hidden" name="idcomp" value="<?php echo $row['IDCOMP']; ?>">
                        <button type="submit" name="adicionar" class="comp-badge">+</button>
                    </form>
                    <?php } ?>

                    <div class="comp-image-horizontal">
                        <img 
                            src="componentes/<?php echo htmlspecialchars($row['IMAGEM']); ?>"
                            alt="<?php echo htmlspecialchars($row['NOME']); ?>"
                            onclick="abrirDetalhes(this)"
                            class="imagem-produto"
                            data-nome="<?php echo htmlspecialchars($row['NOME'], ENT_QUOTES); ?>"
                            data-categoria="<?php echo htmlspecialchars($row['CATEGORIA'], ENT_QUOTES); ?>"
                            data-descricao="<?php echo htmlspecialchars($row['DESCRICAO'], ENT_QUOTES); ?>"
                            data-estoque="<?php echo htmlspecialchars($row['QUANTIDADE'], ENT_QUOTES); ?>">
                    </div>

                    <!-- CONTEÚDO -->
                    <div class="comp-content-horizontal">
                        <span class="comp-category"><?php echo $row['CATEGORIA']; ?></span>

                        <div class="comp-title"><?php echo $row['NOME']; ?>
                            <?php if (($row['STATUS'] ?? 'ATIVO') === 'DESATIVADO') { ?>
                            <span class="tag-desativado">● DESATIVADO</span>
                            <?php } ?>
                        </div>

                        <?php $estoqueBaixo = ($row['QUANTIDADE'] > 0 && $row['QUANTIDADE'] <= ESTOQUE_BAIXO); ?>
                        <div>Estoque: <b class="<?php echo $estoqueBaixo ? 'estoque-baixo' : ''; ?>"><?php echo $row['QUANTIDADE']; ?></b>
                            <?php if ($estoqueBaixo) { ?><span class="tag-estoque-baixo">⚠ Quase acabando</span><?php } ?>
                        </div>
        
                        <div class="comp-meta">
                            <div class="comp-description">
                                <?php echo $row['DESCRICAO'];?>
                            </div>
                        </div>
                    </div>
                </div>

                <?php
                    }
                } else {
                    echo "<p>Nenhum componente encontrado.</p>";
                }

                $stmt->close();
                ?>
            </div>

            <!-- DETALHAMENTO DE ITEM -->
            <div class="modal-detalhes" id="modalDetalhes">
                <div class="modal-conteudo">
                    <button class="fechar-modal" onclick="fecharDetalhes()">&times;</button>
                    <img src="" id="modalImagem" class="modal-imagem">

                    <div class="modal-informacoes">
                        <h2 id="modalNome"></h2>
                        <p>
                            <strong>Estoque disponível:</strong>
                            <span id="modalEstoque"></span>
                        </p>
                        <p>
                            <strong>Categoria:</strong>
                            <span id="modalCategoria"></span>
                        </p>
                        <p>
                            <strong>Descrição:</strong>
                            <span id="modalDescricao"></span>
                        </p>
                    </div>
                </div>
            </div>

            <?php if ($totalPaginas > 1): ?>
                <div class="paginacao">
                    <?php
                    $filtros = ['busca' => $busca,'categoria' => $categoria];?>

                    <!-- ANTERIOR -->
                    <?php if ($pagina > 1): ?>
                        <a href="?<?php echo http_build_query(array_merge($filtros, ['pagina' => $pagina - 1])); ?>">&laquo; Anterior</a>
                    <?php endif; ?>

                    <!-- NÚMEROS -->
                    <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                        <?php if ($i == $pagina): ?><span class="ativa"><?php echo $i; ?></span><?php else: ?>
                            <a href="?<?php echo http_build_query(array_merge($filtros, ['pagina' => $i])); ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <!-- PRÓXIMA -->
                    <?php if ($pagina < $totalPaginas): ?>
                        <a href="?<?php echo http_build_query(array_merge($filtros, ['pagina' => $pagina + 1])); ?>">Próxima &raquo;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script>
    const menuToggle = document.getElementById("menuToggle");
    const menuSuperior = document.getElementById("menuSuperior");

    menuToggle.addEventListener("click", function() {

        menuSuperior.classList.toggle("ativo");
        const aberto = menuSuperior.classList.contains("ativo");

        menuToggle.textContent = aberto ? "✕" : "☰";
        menuToggle.setAttribute("aria-expanded", aberto);
        menuToggle.setAttribute(
            "aria-label",
            aberto ? "Fechar menu" : "Abrir menu"
        );
    });

    function abrirDetalhes(imagem) {
        let modal = document.getElementById("modalDetalhes");

        document.getElementById("modalImagem").src = imagem.src;
        document.getElementById("modalNome").textContent = imagem.dataset.nome;
        document.getElementById("modalCategoria").textContent = imagem.dataset.categoria;
        document.getElementById("modalDescricao").textContent = imagem.dataset.descricao;
        document.getElementById("modalEstoque").textContent = imagem.dataset.estoque;
        
        modal.style.display = "flex";
    }

    function fecharDetalhes() {
        document.getElementById("modalDetalhes").style.display = "none";
    }

    // fecha ao clicar fora da janela
    document.getElementById("modalDetalhes").addEventListener("click", function(event) {
        if (event.target === this) {
            fecharDetalhes();
        }
    });

    // fecha apertando ESC
    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            fecharDetalhes();
        }
    });
    </script>

    <footer>
        <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
    </footer>
</body>
</html>
