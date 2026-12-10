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

if (!defined('ESTOQUE_BAIXO')) { define('ESTOQUE_BAIXO', 3); } // avisa quando restam ESTOQUE_BAIXO unidades ou menos

$idUser = $_SESSION['iduser'];

if (isset($_POST['remover'])) {
    $idCarrinho = $_POST['idcarrinho'];

    $sql = "DELETE FROM CARRINHO
            WHERE IDCARRINHO = ?
            AND IDUSER = ?";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("ii", $idCarrinho, $idUser);
    $stmt->execute();
}

$sql = "SELECT *
        FROM CARRINHO C
        INNER JOIN COMPONENTE CP
        ON C.IDCOMP = CP.IDCOMP
        WHERE C.IDUSER = ?";

$stmt = $conexao->prepare($sql);
$stmt->bind_param("i", $idUser);
$stmt->execute();

$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Carrinho | DRAH</title>

<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: #b7edea;
        color: #333;
        min-height: 100vh;
        padding-top: 80px;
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

    .menu-superior a.active {
        background: white;
        color: #006d77;
    }

    /* CONTAINER */
.main-container {
    max-width: 1200px;
    margin: auto;
    padding: 20px;
    flex: 1;
}

/* SEARCH */
.search-container {
    background: white;
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.search-box {
    display: flex;
    gap: 10px;
}

.search-box input {
    flex: 1;
    padding: 12px;
    border-radius: 20px;
    border: 1px solid #999;
}
.search-box button {
    padding: 12px 20px;
    border-radius: 20px;
    border: none;
    background: #00c2c7;
    color: white;
    cursor: pointer;
}
.search-box button:hover {
    padding: 12px 20px;
    border-radius: 20px;
    border: none;
    background: #006d77;
    color: white;
    cursor: pointer;
}

/* GRID */
.products-grid {
    display: grid;
    gap: 20px;
}

/* CARD */
.horizontal-card {
    display: flex;
    gap: 20px;
    padding: 20px;
    border-radius: 12px;
    border: 2px solid #006d77;
    background: white;
    position: relative;
}

.horizontal-card.selected {
    border-color: green;
}

/* IMAGEM */
.product-image-horizontal img {
    width: 120px;
}

/* BOTÃO REMOVER */
.product-x {
    position: absolute;
    right: 10px;
    top: 10px;
    background: red;
    color: white;
    border: none;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    cursor: pointer;
}

/* CHECKOUT */
.checkout-container {
    margin-top: 20px;
    display: flex;
    justify-content: center;
    gap: 15px;
}

.checkout-button {
    padding: 15px 30px;
    border-radius: 25px;
    border: none;
    background: green;
    color: white;
    cursor: pointer;
}

.checkout-button:disabled {
    background: #333;
}

        .checkout-button:disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.horizontal-card:has(.checkout-button:disabled) {
    opacity: 0.65;
    border-color: #999;
}

.sem-estoque {
    color: red;
}

.indisponivel {
    color: red;
    font-weight: bold;
    margin-left: 10px;
}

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
            <a href="perfil_adm.php">Perfil</a>
            <a href="pedidos_adm.php">Meus Pedidos</a>
            <a href="carrinho_adm.php" class="active">Carrinho</a>
            <a href="paineladm.php">Painel ADM</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <!-- CONTAINER PRINCIPAL -->
    <div class="main-container">
        
        <!-- CONTEÚDO -->
        <main class="content">
            
            <!-- BARRA DE PESQUISA -->
            <div class="search-container">
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="Buscar componentes...">
                    <button onclick="buscar()">Pesquisar</button>
                </div>
            </div>

            <!-- GRID DE PRODUTOS -->
            <form action="novopedido_adm.php" method="POST" id="pedidoForm" onsubmit="return validarSelecao()">
                <div class="products-grid">
                    <?php while($componente = $result->fetch_assoc()) {
                        $desativado = (($componente['STATUS'] ?? 'ATIVO') === 'DESATIVADO');
                        $bloqueado  = $desativado || $componente['QUANTIDADE'] <= 0;
                    ?>

                    <div class="product-card horizontal-card" data-id="<?= $componente['IDCOMP'] ?>">
                        <input 
    class="checkout-button" 
    type="checkbox" 
    name="carrinho[]" 
    value="<?= $componente['IDCARRINHO'] ?>" 
    form="pedidoForm"
    onchange="toggleSelection(this)"
    <?= $bloqueado ? 'disabled' : '' ?>
>

                        <div class="product-image-horizontal">
                            <img src="componentes/<?= $componente['IMAGEM'] ?>" alt="<?= $componente['NOME'] ?>">
                        </div>

                        <div class="product-content-horizontal">
                            <span class="product-category"><?= $componente['CATEGORIA'] ?></span>
                            <div class="product-title"><?= $componente['NOME'] ?>
                                <?php if ($desativado) { ?>
                                    <span class="tag-desativado">● DESATIVADO</span>
                                <?php } ?>
                            </div>
                            <div class="product-description"><?= $componente['DESCRICAO'] ?></div>
                            <div class="estoque">
    Estoque:
    <b class="<?= $componente['QUANTIDADE'] <= 0 ? 'sem-estoque' : '' ?>">
        <?= $componente['QUANTIDADE'] ?>
    </b>

    <?php if ($componente['QUANTIDADE'] <= 0) { ?>
        <span class="indisponivel">Sem estoque</span>
    <?php } ?>
    <?php if ($componente['QUANTIDADE'] > 0 && $componente['QUANTIDADE'] <= ESTOQUE_BAIXO) { ?>
        <span class="tag-estoque-baixo">⚠ Quase acabando</span>
    <?php } ?>
</div>
                        </div>
                        <!-- X -->
                        <button type="button" class="product-x" onclick="removerItem(<?= $componente['IDCARRINHO'] ?>)">X</button>
                    </div>
                    <?php } ?>
                </div>

                <div class="checkout-container">
                    <div class="checkout-info">
                        <span id="selectedCount">0</span> itens selecionados
                    </div>
                    <button type="submit" class="checkout-button" id="checkout" disabled>🛒 Novo Pedido</button>
                </div>
            </form>
            <footer>Copyright © 2026 - 2MB | DRAH - Devolução e Reserva de Aparelhos de Hardware</footer>
        </main>
    </div>

    <script>
        function toggleSelection(checkbox) {
            const card = checkbox.closest('.horizontal-card');
            if (checkbox.checked) {
                card.classList.add('selected');
            } else {
                card.classList.remove('selected');
            }
            updateCheckoutButton();
        }

        function updateCheckoutButton() {
            const checkboxes = document.querySelectorAll('.checkout-button:checked');
            const count = checkboxes.length;
            const btn = document.getElementById('checkout');
            const countDisplay = document.getElementById('selectedCount');
            
            countDisplay.textContent = count;
            btn.disabled = count === 0;
        }

        function validarSelecao() {
            const selecionados = document.querySelectorAll('input[name="carrinho[]"]:checked');

            if (selecionados.length === 0) {
                return false;
            }

            return true;
        }
        function removerItem(idCarrinho) {
            if (confirm('Deseja realmente remover este item do carrinho?')) {
                const form = document.createElement('form');
                form.method = 'POST';

                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'idcarrinho';
                input.value = idCarrinho;

                const button = document.createElement('input');
                button.type = 'hidden';
                button.name = 'remover';
                button.value = '1';

                form.appendChild(input);
                form.appendChild(button);

                document.body.appendChild(form);
                form.submit();
            }
        }

        function finalizarPedido() {
            const selected = document.querySelectorAll('.product-checkbox:checked');

            if (selected.length === 0) {
                alert('Selecione pelo menos um item!');
                return;
            }

            const itens = [];

            selected.forEach(checkbox => {
                const card = checkbox.closest('.horizontal-card');

                itens.push({
                    id: card.dataset.id,
                    nome: card.querySelector('.product-title').textContent
                });
            });

            localStorage.setItem("itensPedido", JSON.stringify(itens));

            window.location.href = "novopedido_adm.php";
        }

        function buscar() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const cards = document.querySelectorAll('.horizontal-card');
            
            cards.forEach(card => {
                const title = card.querySelector('.product-title').textContent.toLowerCase();
                const description = card.querySelector('.product-description').textContent.toLowerCase();
                const category = card.querySelector('.product-category').textContent.toLowerCase();
                
                if (title.includes(searchTerm) || description.includes(searchTerm) || category.includes(searchTerm)) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        document.getElementById('searchInput').addEventListener('keydown', function(event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                buscar();
            }
        });

        updateCheckoutButton();
        window.addEventListener('pageshow', updateCheckoutButton);
    </script>
</body>
</html>