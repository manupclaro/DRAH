<?php
require_once __DIR__ . "/config.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/historico_pedido_funcoes.php";

// Inclui no histórico pedidos antigos ou novos que ainda não tenham nenhum registro.
// Para pedidos antigos, este é apenas o estado atual disponível, não uma recuperação
// das etapas anteriores que nunca foram gravadas.
$pedidosSemHistorico = mysqli_query(
    $conexao,
    "SELECT p.IDPEDIDO
     FROM PEDIDO p
     LEFT JOIN HISTORICO_PEDIDO h ON h.IDPEDIDO = p.IDPEDIDO
     WHERE h.IDPEDIDO IS NULL
     ORDER BY p.IDPEDIDO"
);

if ($pedidosSemHistorico) {
    while ($pedidoSemHistorico = mysqli_fetch_assoc($pedidosSemHistorico)) {
        $idPedidoSemHistorico = (int)$pedidoSemHistorico['IDPEDIDO'];
        registrarHistoricoPedido(
            $conexao,
            $idPedidoSemHistorico,
            'Registro inicial',
            'Sistema',
            'Primeiro estado disponível copiado para a linha do tempo. Ações anteriores à ativação do histórico não podem ser recuperadas automaticamente.'
        );
    }
}

if (!function_exists('h')) {
    function h($valor) {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('dataHistoricoBR')) {
    function dataHistoricoBR($data, $comHora = false) {
        if (empty($data) || strpos((string)$data, '0000-00-00') === 0) {
            return '—';
        }
        $timestamp = strtotime((string)$data);
        return $timestamp ? date($comHora ? 'd/m/Y H:i' : 'd/m/Y', $timestamp) : '—';
    }
}

$sql = "
    SELECT h.*
    FROM HISTORICO_PEDIDO h
    INNER JOIN (
        SELECT IDPEDIDO, MAX(DATA_REGISTRO) AS ULTIMA_ACAO
        FROM HISTORICO_PEDIDO
        GROUP BY IDPEDIDO
    ) ult ON ult.IDPEDIDO = h.IDPEDIDO
    ORDER BY ult.ULTIMA_ACAO DESC, h.IDPEDIDO DESC,
             h.DATA_REGISTRO ASC, h.IDHISTORICO ASC
";

$result = mysqli_query($conexao, $sql);
if (!$result) {
    die("Não foi possível carregar o histórico dos pedidos. Verifique se a tabela HISTORICO_PEDIDO foi criada.");
}

$historicos = [];
while ($linha = mysqli_fetch_assoc($result)) {
    $id = (int)$linha['IDPEDIDO'];
    $historicos[$id][] = $linha;
}

function classeStatusHistorico($status) {
    $normalizado = mb_strtolower(trim((string)$status), 'UTF-8');
    if (str_contains($normalizado, 'altera')) return 'alteracao';
    if (str_contains($normalizado, 'aprov')) return 'aprovado';
    if (str_contains($normalizado, 'retir')) return 'retirado';
    if (str_contains($normalizado, 'devolv')) return 'devolvido';
    if (str_contains($normalizado, 'recus')) return 'recusado';
    if (str_contains($normalizado, 'cancel')) return 'cancelado';
    return 'analise';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Histórico de Pedidos | DRAH</title>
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
        padding-top: 140px;
    }

    /* HEADER - mantido igual ao painel_devolverpedidos */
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

  /* CONTAINER E TÍTULO - iguais ao painel_devolverpedidos */
  .container {
    width: 100%;
    padding: 8px 18px;
    flex: 1;
  }

  h2 {
    text-align: center;
    color: #006d77;
    font-size: 24px;
    margin-bottom: 20px;
    font-weight: 800;
  }

  /* PESQUISA E CARDS - mesmo padrão do painel_devolverpedidos */
  .pedido-card {
    width: 90%;
    max-width: 750px;
    background: white;
    border-left: 6px solid #006d77;
    border-radius: 14px;
    padding: 18px;
    margin: 18px auto;
    position: relative;
  }

  .pedido-card:hover {
    border: 2px solid #00c2c7;
    border-left: 6px solid #006d77;
  }

  /* AGRUPAMENTO DOS REGISTROS DE CADA PEDIDO */
  .pedido-grupo {
    width: 90%;
    max-width: 750px;
    margin: 18px auto 28px auto;
  }

  .pedido-grupo-titulo {
    background: #006d77;
    color: white;
    font-size: 18px;
    font-weight: 800;
    padding: 12px 18px;
    border-radius: 12px;
    margin-bottom: 12px;
  }

  /* Cada alteração de status continua em um cartão separado */
  .pedido-grupo .pedido-card {
    width: 100%;
    max-width: none;
    margin: 12px 0;
  }

  .evento-titulo {
    color: #006d77;
    font-size: 17px;
    font-weight: 800;
    margin: 14px 0 10px;
    padding-bottom: 8px;
    border-bottom: 1px solid #b7edea;
  }

  .registro-status.analise {
    background: #e5ffff;
    color: #006d77;
  }

  .registro-status.alteracao {
    background: #fff3cd;
    color: #856404;
  }

  .registro-status.aprovado,
  .registro-status.devolvido {
    background: #d4edda;
    color: #155724;
  }

  .registro-status.retirado {
    background: #d1ecf1;
    color: #0c5460;
  }

  .registro-status.recusado,
  .registro-status.cancelado {
    background: #f8d7da;
    color: #721c24;
  }

  .pedido-card p {
    line-height: 1.45;
    overflow-wrap: anywhere;
  }

  .bloco-componentes {
    margin-top: 14px;
    padding: 12px 14px;
    background: #e5fffa;
    border-left: 4px solid #00c2c7;
    border-radius: 10px;
  }

  .bloco-componentes strong {
    display: block;
    color: #006d77;
    margin-bottom: 8px;
  }

  .componente-historico {
    background: white;
    padding: 7px 10px;
    border-radius: 8px;
    margin: 6px 0;
  }

  .descricao-evento {
    margin-top: 14px;
    padding: 12px 14px;
    background: #f2fbfa;
    border-left: 4px solid #006d77;
    border-radius: 10px;
    font-size: 15px;
    line-height: 1.5;
    overflow-wrap: anywhere;
  }

  .status-prazo {
    font-size: 14px;
    font-weight: 700;
    padding: 6px 10px;
    border-radius: 8px;
    text-align: center;
    margin-bottom: 10px;
  }

  .dentro {background: #b7f5c2; color: green;}

  .label {font-weight:700; color: #006d77;}
  p {font-size:15px; color:#333; margin:5px 0;}

  /* RODAPÉ */
    footer {
        bottom: 15px;
        font-size: 12px;
        color: #666;
        text-align: center;
        margin-top: 25px;
        margin-bottom: 25px;
    }

    .sem-historico {
        background: white;
        width: 100%;
        max-width: 700px;
        margin: 40px auto;
        padding: 40px 30px;
        border-radius: 20px;
        text-align: center;
    }

    .sem-historico h3 {
        color: #006d77;
        font-size: 30px;
        margin-bottom: 10px;
    }

    .sem-historico p {
        color: #666;
        font-size: 17px;
        margin-bottom: 25px;
    }

    .sem-historico img {
        width: 100%;
        max-width: 320px;
        height: auto;
    }
    /* SUB NAV */
    .subnav {
        position: fixed;
        top: 80px;
        left: 0;
        width: 100%;
        display: flex;
        justify-content: center;
        gap: 18px;
        padding: 10px 0;
        background: #b7edea;
        z-index: 999;
    }

    .subnav a {
        background: #e5ffff;
        color: #006d77;
        text-decoration: none;
        padding: 10px 18px;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 700;
    }

    .subnav a:hover,
    .subnav a.active {
        background: #006d77;
        color: white;
    }
</style>
</head>
<body>
<!-- HEADER -->
<header>
    <div class="logo">
        <a href="index_adm.php"><img src="imagens/logo_branco.png" alt="Devolução e Reserva de Aparelhos de Hardware"></a>
    </div>
    <nav class="menu-superior">
        <a href="index_adm.php">Início</a>
        <a href="painel_pedidos.php" class="active">Pedidos</a>
        <a href="paineladm.html">Painel ADM</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>
<!-- SUB NAV -->
<div class="subnav">
    <a href="painel_avaliarpedidos.php">Avaliar Pedidos</a>
    <a href="painel_historicopedidos.php" class="active">Histórico de Pedidos</a>
    <a href="painel_devolverpedidos.php">Devolver Pedidos</a>
</div>
<div class="container">
    <h2>📜 Histórico Completo de Pedidos</h2>

    <div class="search-bar" style="display:flex; justify-content:center; margin-bottom:22px;">
        <input
            type="text"
            id="pesquisa"
            placeholder="🔍 Pesquisar pedidos..."
            style="
                width:90%;
                max-width:500px;
                padding:12px;
                border-radius:12px;
                border:2px solid #006d77;
                font-size:15px;
                outline:none;
            "
            onkeyup="filtrarPedidos()"
        />
    </div>

<?php if (!empty($historicos)): ?>
    <?php foreach ($historicos as $idPedido => $registros): ?>
        <div class="pedido-grupo pedido-item">
            <div class="pedido-grupo-titulo">Pedido #<?= (int)$idPedido ?></div>

            <?php foreach ($registros as $registro):
                $dados = json_decode($registro['DADOS_JSON'] ?? '', true);
                if (!is_array($dados)) $dados = [];
                $usuario = $dados['usuario'] ?? [];
                $datas = $dados['datas'] ?? [];
                $componentes = $dados['componentes'] ?? [];
                if (!is_array($componentes)) $componentes = [];
                $classe = classeStatusHistorico($registro['STATUSPEDIDO'] ?? '');
                $statusExibicao = ($registro['STATUSPEDIDO'] ?? '') === 'Pendente'
                    ? 'Pedido em Análise'
                    : ($registro['STATUSPEDIDO'] ?? 'Não informado');
            ?>
                <div class="pedido-card">
                    <div class="status-prazo registro-status <?= h($classe) ?>">
                        Status: <?= h($statusExibicao) ?>
                    </div>

                    <div class="evento-titulo">
                        <?= h($registro['EVENTO'] ?? 'Atualização do pedido') ?>
                    </div>

                    <p>
                        <span class="label">Data e hora do registro:</span>
                        <?= dataHistoricoBR($registro['DATA_REGISTRO'] ?? null, true) ?>
                    </p>
                    <p>
                        <span class="label">Usuário:</span>
                        <?= h($usuario['nome'] ?? 'Não informado') ?>
                    </p>
                    <p>
                        <span class="label">Email:</span>
                        <?= h($usuario['email'] ?? 'Não informado') ?>
                    </p>
                    <p>
                        <span class="label">Telefone:</span>
                        <?= h($usuario['telefone'] ?? 'Não informado') ?>
                    </p>
                    <p>
                        <span class="label">Data do pedido:</span>
                        <?= dataHistoricoBR($datas['pedido'] ?? null) ?>
                    </p>
                    <p>
                        <span class="label">Data de retirada:</span>
                        <?= dataHistoricoBR($datas['retirada'] ?? null) ?>
                    </p>
                    <p>
                        <span class="label">Devolução prevista:</span>
                        <?= dataHistoricoBR($datas['devolucao_prevista'] ?? null) ?>
                    </p>
                    <p>
                        <span class="label">Devolução real:</span>
                        <?= dataHistoricoBR($datas['devolucao_real'] ?? null) ?>
                    </p>
                    <p>
                        <span class="label">Justificativa:</span>
                        <?= nl2br(h($dados['justificativa'] ?? '—')) ?>
                    </p>
                    <p>
                        <span class="label">Observações do pedido:</span>
                        <?= nl2br(h($dados['observacoes'] ?? '—')) ?>
                    </p>

                    <div class="bloco-componentes">
                        <strong>Componentes e quantidades:</strong>
                        <?php if (!empty($componentes)): ?>
                            <?php foreach ($componentes as $componente): ?>
                                <p class="componente-historico">
                                    <?= h($componente['nome'] ?? 'Componente') ?> —
                                    Quantidade: <?= (int)($componente['quantidade'] ?? 0) ?>
                                </p>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="componente-historico">Nenhum componente registrado neste momento.</p>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($registro['DESCRICAO'])): ?>
                        <div class="descricao-evento">
                            <span class="label">Detalhes desta ação:</span><br>
                            <?= nl2br(h($registro['DESCRICAO'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <div class="sem-historico">
        <h3>📭 Nenhum histórico encontrado</h3>
        <p>Ainda não existem registros de pedidos. Depois de configurar a tabela, execute a migração inicial.</p>
        <img src="imagens/sem_pedidos.png" alt="Nenhum pedido encontrado">
    </div>
<?php endif; ?>

    <footer>
        Copyright © 2026 - 2MB | DRAH - Devolução e Reserva de Aparelhos de Hardware
    </footer>
</div>

<script>
function filtrarPedidos() {
    const input = document.getElementById("pesquisa").value.toLowerCase();
    document.querySelectorAll(".pedido-item").forEach(pedido => {
        pedido.style.display = pedido.innerText.toLowerCase().includes(input) ? "block" : "none";
    });
}
</script>
</body>
</html>
