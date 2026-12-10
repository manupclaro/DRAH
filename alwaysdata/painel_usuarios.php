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


// =====================================================
// BUSCAR HISTÓRICO DE PEDIDOS DO USUÁRIO
// =====================================================

if (isset($_POST['buscar_historico'])) {

    header('Content-Type: application/json; charset=utf-8');

    $iduser = intval($_POST['iduser']);

    $sql = "SELECT
                P.IDPEDIDO,
                P.STATUSPEDIDO,
                P.JUSTIFICATIVA,
                P.OBSERVACOES,
                P.DATA_PEDIDO,
                P.DATA_RETIRADA,
                P.DATA_PREVIADEV,
                P.DATA_DEVOLUCAO,
                C.NOME AS COMPONENTE,
                PC.QUANTIDADE
            FROM PEDIDO P
            LEFT JOIN PEDIDO_COMP PC
                ON P.IDPEDIDO = PC.IDPEDIDO
            LEFT JOIN COMPONENTE C
                ON PC.IDCOMP = C.IDCOMP
            WHERE P.IDUSER = ?
            ORDER BY P.DATA_PEDIDO DESC, P.IDPEDIDO DESC";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("i", $iduser);
    $stmt->execute();

    $resultado_historico = $stmt->get_result();

    $pedidos = [];

    while ($linha = $resultado_historico->fetch_assoc()) {

        $idpedido = $linha['IDPEDIDO'];

        if (!isset($pedidos[$idpedido])) {

            $pedidos[$idpedido] = [
                'id' => $linha['IDPEDIDO'],
                'status' => $linha['STATUSPEDIDO'],
                'justificativa' => $linha['JUSTIFICATIVA'],
                'observacoes' => $linha['OBSERVACOES'],
                'data_pedido' => $linha['DATA_PEDIDO'],
                'data_retirada' => $linha['DATA_RETIRADA'],
                'data_previa' => $linha['DATA_PREVIADEV'],
                'data_devolucao' => $linha['DATA_DEVOLUCAO'],
                'componentes' => []
            ];
        }

        if ($linha['COMPONENTE'] !== null) {

            $pedidos[$idpedido]['componentes'][] = [
                'nome' => $linha['COMPONENTE'],
                'quantidade' => $linha['QUANTIDADE']
            ];
        }
    }

    echo json_encode(array_values($pedidos));

    $stmt->close();
    $conexao->close();
    exit;
}

// =====================================================
// ALTERAR TIPO DO USUÁRIO
// =====================================================

if (isset($_POST['alterar_tipo'])) {

    $iduser = intval($_POST['iduser']);
    $novo_tipo = intval($_POST['novo_tipo']);

    $sql = "UPDATE USUARIO 
            SET TIPOUSUA = ?
            WHERE IDUSER = ?";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("ii", $novo_tipo, $iduser);

    if ($stmt->execute()) {

        header("Location: painel_usuarios.php");
        exit;

    } else {

        echo "Erro ao alterar o tipo do usuário.";

    }

    $stmt->close();
}


// =====================================================
// DESATIVAR USUÁRIO
// =====================================================

if (isset($_POST['desativar_usuario'])) {

    $iduser = intval($_POST['iduser']);


    // Verifica se o usuário possui pedido em andamento

    $sql = "SELECT COUNT(*) AS total
            FROM PEDIDO
            WHERE IDUSER = ?
            AND STATUSPEDIDO IN (
                'Pedido em Análise',
                'Pedido Aprovado',
                'Pedido Retirado'
            )";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("i", $iduser);
    $stmt->execute();

    $resultado_pedido = $stmt->get_result();
    $dados_pedido = $resultado_pedido->fetch_assoc();

    $stmt->close();


    // Se houver pedido em andamento, não permite desativar

    if ($dados_pedido['total'] > 0) {

        echo "<script>
                alert('Este usuário não pode ser desativado pois possui pedido em andamento.');
                window.location.href='painel_usuarios.php';
              </script>";

        exit;
    }


    // Apenas desativa o usuário.
    // O registro continua no banco para preservar o histórico.

    $sql = "UPDATE USUARIO
            SET ATIVO = 0
            WHERE IDUSER = ?";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("i", $iduser);

    if ($stmt->execute()) {

        header("Location: painel_usuarios.php");
        exit;

    } else {

        echo "Erro ao desativar usuário.";

    }

    $stmt->close();
}


// =====================================================
// REATIVAR USUÁRIO
// =====================================================

if (isset($_POST['reativar_usuario'])) {

    $iduser = intval($_POST['iduser']);

    $sql = "UPDATE USUARIO
            SET ATIVO = 1
            WHERE IDUSER = ?";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("i", $iduser);

    if ($stmt->execute()) {

        header("Location: painel_usuarios.php");
        exit;

    } else {

        echo "Erro ao reativar usuário.";

    }

    $stmt->close();
}


// =====================================================
// BUSCAR USUÁRIOS
// =====================================================

$sql = "SELECT 
            IDUSER,
            NOME,
            EMAIL,
            TELEFONE,
            CPF,
            TIPOUSUA,
            ATIVO
        FROM USUARIO
        ORDER BY ATIVO DESC, NOME ASC";

$resultado = $conexao->query($sql);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>

<title>Gerenciar Usuários</title>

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

    .menu-superior a.active {
        background: white;
        color: #006d77;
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

  h2 {
    text-align:center;
    color:#006d77;
    font-size:24px;
    font-weight:800;
  }

  /* PESQUISA */
  .search-bar input {
    width: 90%;
    max-width: 500px;
    padding: 10px 14px;
    border-radius: 30px;
    border: 2px solid #006d77;
    font-size: 16px;
    outline: none;
  }

  /* LISTAGEM DE USUÁRIOS */
  .users-list {
    margin-top: 25px;
    width: 95%;
    max-width: 900px;
    display: flex;
    flex-direction: column;
    gap: 18px;
  }

 .user-card {
    background: white;
    border-left: 6px solid #00c2c7;
    border-radius: 14px;
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.user-card.adm {
    border-left-color: #00c2c7;
}

.user-card.padrao {
    border-left-color: #ff7f50;
}

.user-card.inativo {
    border-left-color: #999;
}

  .user-info span {
    display: block;
    font-size: 15px;
    color: #003F47;
    font-weight: 600;
  }
.btn-reativar {
    flex: 1;
    padding: 10px;
    border-radius: 20px;
    border: 2px solid #006d77;
    background: #E5FFFA;
    color: #006d77;
    font-weight: bold;
    cursor: pointer;
}

.btn-reativar:hover {
    background: #006d77;
    color: white;
}
  /* BOTÕES */
  .btn-group {
    margin-top: 10px;
    display: flex;
    gap: 12px;
  }


  .btn-edit, .btn-del {
    flex: 1;
    padding: 10px;
    border-radius: 20px;
    border: 2px solid;
    font-weight: bold;
    cursor: pointer;
  }

  .btn-edit {
    border-color: #006d77;
    background: #E5FFFA;
    color: #006d77;
  }
  .btn-edit:hover {
    background: #006d77;
    color: white;
  }
  .btn-tipo {
    flex: 1;
    padding: 10px;
    border-radius: 20px;
    border: 2px solid #006d77;
    background: #E5FFFA;
    color: #006d77;
    font-weight: bold;
    cursor: pointer;
}

.btn-tipo:hover {
    background: #006d77;
    color: white;
}

  .btn-del {
    border-color: #ff7f50;
    background: #fff2e5;
    color: red;
  }
  .btn-del:hover {
    background: #ff7f50;
    color: white;
  }

.btn-eye {
    border: none;
    background: transparent;
    cursor: pointer;
    font-size: 16px;
    padding: 2px 5px;
}


/* TAG DE STATUS */

.status-historico {
    display: inline-block;
    width: fit-content;
    padding: 5px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.3px;
}

.status-recusado {
    background: #ffe3e0;
    color: #c0392b;
}

.status-aprovado {
    background: #d9f5e3;
    color: #21834a;
}

.status-retirado {
    background: #fff0ce;
    color: #a66b00;
}

.status-devolvido {
    background: #d9f2f5;
    color: #006d77;
}

.status-analise {
    background: #eee5ff;
    color: #6941a5;
}

.status-outro {
    background: #eeeeee;
    color: #555;
}/* COMPONENTES DO PEDIDO */

.lista-componentes-historico {
    margin-top: 10px;
}

.componente-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 5px;
    border-bottom: 1px solid #dcecea;
    font-size: 14px;
    color: #444;
}

.componente-item:last-child {
    border-bottom: none;
}

.componente-quantidade {
    color: #006d77;
    font-weight: 700;
    min-width: 30px;
}

.componente-nome {
    font-weight: 500;
}
.pedido-historico {
    background: white;
    border: none;
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 15px;
    box-shadow: 0 1px 5px rgba(0, 0, 0, 0.04);
    border-bottom: 1px solid #d6d6d6;
}

.pedido-topo {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}

.pedido-topo h4 {
    color: #006d77;
    font-size: 17px;
}


.sem-pedidos {
    text-align: center;
    padding: 25px;
    background: white;
    color: #557477;
    border-radius: 10px;
}

@media (max-width: 600px) {
    .dados-pedido {
        grid-template-columns: 1fr;
    }

    .historico-inline {
        padding: 12px;
    }
}
.historico-topo {
    display: flex;
    justify-content: flex-start;
    align-items: center;
    margin-bottom: 18px;
}

.historico-topo h3 {
    color: #006d77;
    font-size: 20px;
}

/* BOTÃO HISTÓRICO */
.btn-historico {
    flex: 0 0 auto !important;
    width: fit-content;
    padding: 9px 20px;
    align-self: flex-start;
    white-space: nowrap;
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
            <a href="painel_usuarios.php" class="active">Usuários</a>
            <a href="paineladm.php">Painel ADM</a>
            <a href="logout.php">Logout</a>
        </nav>
  </header>

<div class="container">


    <h2>Gerenciar Usuários</h2>


    <!-- PESQUISA -->

    <div class="search-bar" style="margin-top:18px;">

        <input
            type="text"
            id="pesquisa"
            placeholder=" Pesquisar usuários..."
            onkeyup="pesquisarUsuarios()"
        >

    </div>


    <!-- LISTAGEM -->

    <div class="users-list" id="listaUsuarios">


        <?php if ($resultado && $resultado->num_rows > 0): ?>


            <?php while ($usuario = $resultado->fetch_assoc()): ?>


                <?php

                /*
                 * DEFINIR A COR DA LINHA
                 *
                 * Inativo = cinza
                 * ADM = ciano
                 * Padrão = laranja
                 */

                if ($usuario['ATIVO'] == 0) {

                    $classeCard = "inativo";

                    $tipoTexto = "Usuário inativo";

                    $tipoClasse = "tipo-inativo";

                } elseif ($usuario['TIPOUSUA'] == 1) {

                    $classeCard = "adm";

                    $tipoTexto = "Administrador";

                    $tipoClasse = "tipo-adm";

                } else {

                    $classeCard = "padrao";

                    $tipoTexto = "Usuário padrão";

                    $tipoClasse = "tipo-padrao";

                }


                /*
                 * MASCARAR CPF
                 */

                $cpf = $usuario['CPF'];

                if (!empty($cpf)) {

                    $cpfMascarado =
                        substr($cpf, 0, 3) .
                        ".***.***-" .
                        substr($cpf, -2);

                } else {

                    $cpfMascarado = "Não informado";

                }

                ?>


                <!-- CARD DO USUÁRIO -->

                <div
                    class="user-card <?php echo $classeCard; ?>"
                    data-nome="<?php echo strtolower($usuario['NOME']); ?>"
                    data-email="<?php echo strtolower($usuario['EMAIL']); ?>"
                    data-telefone="<?php echo strtolower($usuario['TELEFONE']); ?>"
                >


                    <div class="user-info">


                        <!-- NOME -->

                        <span>

                            <strong>Nome:</strong>

                            <?php
                            echo htmlspecialchars($usuario['NOME']);
                            ?>

                        </span>


                        <!-- EMAIL -->

                        <span>

                            <strong>Email:</strong>

                            <?php
                            echo htmlspecialchars($usuario['EMAIL']);
                            ?>

                        </span>


                        <!-- TELEFONE -->

                        <span>

                            <strong>Telefone:</strong>

                            <?php
                            echo htmlspecialchars($usuario['TELEFONE']);
                            ?>

                        </span>


                        <!-- CPF -->

                        <span>

                            <strong>CPF:</strong>

                            <span class="cpf-container">

                                <span
                                    class="cpf"
                                    data-real="<?php echo htmlspecialchars($cpf); ?>"
                                    data-masked="<?php echo htmlspecialchars($cpfMascarado); ?>"
                                >

                                    <?php
                                    echo htmlspecialchars($cpfMascarado);
                                    ?>

                                </span>


                                <?php if (!empty($cpf)): ?>

                                  

                                <?php endif; ?>


                            </span>

                        </span>


                        <!-- TIPO -->

                        <span>

                            <strong>Tipo:</strong>

                            <span class="tipo <?php echo $tipoClasse; ?>">

                                <?php echo $tipoTexto; ?>

                            </span>

                        </span>


                    </div>


                    <!-- BOTÕES -->

                    <div class="btn-group">



<button
    type="button"
 class="btn-tipo btn-historico"
    onclick="verHistorico(
        <?php echo $usuario['IDUSER']; ?>,
        this
    )"
>
 Ver histórico
</button>




                        <?php if ($usuario['ATIVO'] == 1): ?>


          


                            <!-- ALTERAR TIPO -->

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="iduser"
                                    value="<?php echo $usuario['IDUSER']; ?>"
                                >


                                <?php if ($usuario['TIPOUSUA'] == 1): ?>


                                    <input
                                        type="hidden"
                                        name="novo_tipo"
                                        value="0"
                                    >


                                    <button
                                        type="submit"
                                        name="alterar_tipo"
                                        class="btn-tipo"
                                        onclick="return confirm('Deseja transformar este administrador em usuário padrão?')"
                                    >

                                        ↔ Tornar padrão

                                    </button>


                                <?php else: ?>


                                    <input
                                        type="hidden"
                                        name="novo_tipo"
                                        value="1"
                                    >


                                    <button
                                        type="submit"
                                        name="alterar_tipo"
                                        class="btn-tipo"
                                        onclick="return confirm('Deseja transformar este usuário em administrador?')"
                                    >

                                        ↔ Tornar ADM

                                    </button>


                                <?php endif; ?>


                            </form>


                            <!-- DESATIVAR -->

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="iduser"
                                    value="<?php echo $usuario['IDUSER']; ?>"
                                >


                                <button
                                    type="submit"
                                    name="desativar_usuario"
                                    class="btn-del"
                                    onclick="return confirm('Tem certeza que deseja desativar este usuário?')"
                                >

                                     🗙 Desativar

                                </button>

                            </form>


                        <?php else: ?>


                            <!-- REATIVAR -->

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="iduser"
                                    value="<?php echo $usuario['IDUSER']; ?>"
                                >


                                <button
                                    type="submit"
                                    name="reativar_usuario"
                                    class="btn-reativar"
                                    onclick="return confirm('Deseja reativar este usuário?')"
                                >

                                    ↻ Reativar

                                </button>

                            </form>




                        <?php endif; ?>


                    </div>


<!-- ÁREA DO HISTÓRICO DO USUÁRIO -->

<div
    id="historico-<?php echo $usuario['IDUSER']; ?>"
    class="historico-inline"
    style="display: none;"
>
</div>

                </div>


            <?php endwhile; ?>


        <?php else: ?>


            <div style="text-align:center; padding:30px;">

                Nenhum usuário cadastrado no sistema.

            </div>


        <?php endif; ?>
</div>

<script>
// =====================================================
// PESQUISA
// =====================================================

function pesquisarUsuarios() {

    const pesquisa =
        document
        .getElementById("pesquisa")
        .value
        .toLowerCase();


    const usuarios =
        document.querySelectorAll(".user-card");


    usuarios.forEach(function(usuario) {


        const nome =
            usuario.getAttribute("data-nome");


        const email =
            usuario.getAttribute("data-email");


        const telefone =
            usuario.getAttribute("data-telefone");


        if (
            nome.includes(pesquisa) ||
            email.includes(pesquisa) ||
            telefone.includes(pesquisa)
        ) {

            usuario.style.display = "flex";

        } else {

            usuario.style.display = "none";

        }

    });

}



// =====================================================
// VISUALIZAR HISTÓRICO DO USUÁRIO
// =====================================================

async function verHistorico(iduser, botao) {

    const historico = document.getElementById("historico-" + iduser);

    // Se já estiver aberto, fecha
    if (historico.style.display === "block") {

        historico.style.display = "none";
        botao.textContent = "Ver histórico";

        return;
    }

    // Fecha outros históricos abertos
    document.querySelectorAll(".historico-inline").forEach(function(area) {
        area.style.display = "none";
    });

    document.querySelectorAll(".btn-tipo").forEach(function(btn) {
        if (btn.textContent.includes("Fechar histórico")) {
            btn.textContent = "Ver histórico";
        }
    });

    historico.style.display = "block";
    botao.textContent = "✕ Fechar histórico";

    // Se já carregou anteriormente, não precisa consultar novamente
    if (historico.dataset.carregado === "sim") {
        return;
    }

    historico.textContent = "Carregando histórico...";

    try {

        const dados = new URLSearchParams();

        dados.append("buscar_historico", "1");
        dados.append("iduser", iduser);

        const resposta = await fetch("painel_usuarios.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: dados
        });

        if (!resposta.ok) {
            throw new Error("Erro ao buscar histórico.");
        }

        const pedidos = await resposta.json();

        historico.replaceChildren();

        // Cabeçalho
        const topo = document.createElement("div");
        topo.className = "historico-topo";

        const titulo = document.createElement("div");

        const h3 = document.createElement("h3");
        h3.textContent = "Histórico de pedidos";

        const quantidade = document.createElement("p");
        quantidade.textContent =
            pedidos.length + (pedidos.length === 1
                ? " pedido encontrado"
                : " pedidos encontrados");

        titulo.append(h3, quantidade);

topo.appendChild(titulo);
        historico.appendChild(topo);

        // Caso não existam pedidos
        if (pedidos.length === 0) {

            const mensagem = document.createElement("div");
            mensagem.className = "sem-pedidos";
            mensagem.textContent =
                "Este usuário ainda não possui pedidos registrados.";

            historico.appendChild(mensagem);

            historico.dataset.carregado = "sim";
            return;
        }

        // Exibir cada pedido
        pedidos.forEach(function(pedido) {

            const card = document.createElement("div");
            card.className = "pedido-historico";

            // Cabeçalho do pedido
            const cabecalho = document.createElement("div");
            cabecalho.className = "pedido-topo";

            const nomePedido = document.createElement("h4");
            nomePedido.textContent = "Pedido #" + pedido.id;

            const status = document.createElement("span");
            status.className = "status-historico";

            status.textContent = pedido.status || "Sem status";

            const situacao = (pedido.status || "").toLowerCase();

            if (situacao.includes("recus")) {
                status.classList.add("status-recusado");
            } else if (situacao.includes("devolv")) {
                status.classList.add("status-devolvido");
            } else if (situacao.includes("retir")) {
                status.classList.add("status-retirado");
            } else if (situacao.includes("aprov")) {
                status.classList.add("status-aprovado");
            } else if (situacao.includes("análise") ||
                       situacao.includes("analise")) {
                status.classList.add("status-analise");
            } else {
                status.classList.add("status-outro");
            }

            cabecalho.append(nomePedido, status);
            card.appendChild(cabecalho);

            // Informações e datas
            const dadosPedido = document.createElement("div");
            dadosPedido.className = "dados-pedido";

            function adicionarDado(rotulo, valor) {

                const div = document.createElement("div");
                div.className = "dado-pedido";

                const strong = document.createElement("strong");
                strong.textContent = rotulo;

                const span = document.createElement("span");
                span.textContent = formatarData(valor);

                div.append(strong, span);
                dadosPedido.appendChild(div);
            }

            adicionarDado("Solicitação: ", pedido.data_pedido);
            adicionarDado("Retirada: ", pedido.data_retirada);
            adicionarDado("Previsão de devolução: ", pedido.data_previa);
            adicionarDado("Devolução: ", pedido.data_devolucao);

            card.appendChild(dadosPedido);

            // Componentes
            const componentes = document.createElement("div");
            componentes.className = "componentes-historico";

            const tituloComponentes = document.createElement("strong");
            tituloComponentes.textContent = "Componentes solicitados";
const lista = document.createElement("div");
lista.className = "lista-componentes-historico";

pedido.componentes.forEach(function(componente) {

    const item = document.createElement("div");
    item.className = "componente-item";

    const quantidade = document.createElement("span");
    quantidade.className = "componente-quantidade";
    quantidade.textContent = componente.quantidade + " ×";

    const nome = document.createElement("span");
    nome.className = "componente-nome";
    nome.textContent = componente.nome;

    item.append(quantidade, nome);

    lista.appendChild(item);
});
            componentes.append(tituloComponentes, lista);
            card.appendChild(componentes);

            // Justificativa e observações
            if (pedido.justificativa || pedido.observacoes) {

                const extras = document.createElement("div");
                extras.className = "info-extra";

                if (pedido.justificativa) {
                    const p = document.createElement("p");
                    p.textContent = "Justificativa: " + pedido.justificativa;
                    extras.appendChild(p);
                }

                if (pedido.observacoes) {
                    const p = document.createElement("p");
                    p.textContent = "Observações: " + pedido.observacoes;
                    extras.appendChild(p);
                }

                card.appendChild(extras);
            }

            historico.appendChild(card);

        });

        historico.dataset.carregado = "sim";

    } catch (erro) {

        console.error(erro);

        historico.textContent =
            "Não foi possível carregar o histórico. Tente novamente.";

        // Permite tentar novamente
        delete historico.dataset.carregado;
    }
}


// =====================================================
// FORMATAR DATAS
// =====================================================

function formatarData(data) {

    if (!data) {
        return "Não informado";
    }

    const partes = data.substring(0, 10).split("-");

    if (partes.length !== 3) {
        return data;
    }

    const dataFormatada =
        partes[2] + "/" + partes[1] + "/" + partes[0];

    if (data.length > 10) {
        return dataFormatada + " às " + data.substring(11, 16);
    }

    return dataFormatada;
}


</script>

    <footer>
        <p>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</p>
    </footer>
</body>
</html>