<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: login.php");
    exit();
}

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: catalogo.php");
    exit();
}

require_once __DIR__ . "/config.php";
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"/>
<link rel="stylesheet" href="styleadm.css">
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Painel Administrativo | DRAH</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }
  
  body {
    margin: 0;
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
        height: 80px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0 32px;
        background: #006d77;
        z-index: 1000;
    }

    .logo {
        display: flex;
        align-items: center;
        gap: 15px;
    }  

    .logo img {
        height: 50px;
        width: auto;
        display: block;
    }

    .menu-superior {
        display: flex;
        gap: 15px;
        align-items: center;
    }

    .menu-superior a {
        background: #00c2c7;
        color: white;
        border: none;
        padding: 10px 22px;
        border-radius: 20px;
        font-weight: 600;
        text-decoration: none !important;
    }

    .menu-superior a:hover {
        background: #006d77;
    }

  /* CONTAINER */
  .container {
    width: 100%;
    background: #E5FFFA;
    flex: 1;
    padding: 30px 18px;
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  h1 {
    font-weight: bold;
    font-size: 75px;
    color: #00171A;
    text-align: center;
    margin-top: 50px;
    margin-bottom: 50px;
  }

  /* MENU DE OPCOES */
  .menu {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    max-width: 600px;
    margin: 0 auto;
  }

  .menu a {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    flex: 1 1 calc(50% - 20px);
    height: 120px;
    background: white;
    color: #00171A;
    text-decoration: none;
    font-weight: bold;
    border-radius: 12px;
    border: 2px solid #003F47;
    font-size: 20px;
  }

  .menu a:hover {
    background: #E5FFFA;
    color: #006d77;
    border: 3px solid #006d77;
  }

  .menu i {
    font-size: 35px;
  }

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
</style>
</head>

<body>
  <!-- HEADER -->
  <header>
    <div class="logo">
      <a href="catalogo_adm.php"><img src="imagens/logo_branco.png" alt="Devolução e Reserva de Aparelhos de Hardware"></a>
    </div>
    <nav class="menu-superior">
      <a href="catalogo_adm.php">Início</a>
      <a href="logout.php">Logout</a>
    </nav>
  </header>


<!-- ===== LAYOUT LATERAL ===== -->
<div class="container-geral">
  <h1>PAINEL ADM</h1>

  <div class="menu">
    <a href="painel_pedidos.php"><i class="fa-solid fa-box"></i> Pedidos</a>
    <a href="painel_componentes.php"><i class="fa-solid fa-gear"></i> Componentes</a>
    <a href="painel_usuarios.php"><i class="fa-solid fa-user"></i> Usuários</a>
    <a href="painel_solicitaradm.php"><i class="fa-solid fa-lock"></i> Administradores</a>
  </div>
</div>

<footer>
  <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
</footer>
</body>
</html>
