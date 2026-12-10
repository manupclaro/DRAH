<?php
/*
 * Funções compartilhadas para registrar a linha do tempo dos pedidos.
 * Cada registro salva uma cópia dos dados e dos componentes daquele momento.
 */

// Somente administradores (TIPOUSUA = 1) acessam este painel
if (($_SESSION['tipo'] ?? 0) != 1) {
    header("Location: catalogo.php");
    exit();
}

if (!function_exists('registrarHistoricoPedido')) {
    function registrarHistoricoPedido(
        mysqli $conexao,
        int $idPedido,
        string $evento,
        string $responsavel = 'Sistema',
        string $descricao = ''
    ): void {
        $sqlPedido = "
            SELECT
                p.IDPEDIDO,
                p.IDUSER,
                p.STATUSPEDIDO,
                p.DATA_PEDIDO,
                p.DATA_RETIRADA,
                p.DATA_PREVIADEV,
                p.DATA_DEVOLUCAO,
                p.JUSTIFICATIVA,
                p.OBSERVACOES,
                u.NOME,
                u.EMAIL,
                u.TELEFONE
            FROM PEDIDO p
            INNER JOIN USUARIO u ON u.IDUSER = p.IDUSER
            WHERE p.IDPEDIDO = ?
            LIMIT 1
        ";

        $stmtPedido = mysqli_prepare($conexao, $sqlPedido);
        if (!$stmtPedido) {
            throw new Exception('Não foi possível preparar a leitura dos dados do pedido para o histórico.');
        }

        mysqli_stmt_bind_param($stmtPedido, 'i', $idPedido);
        if (!mysqli_stmt_execute($stmtPedido)) {
            mysqli_stmt_close($stmtPedido);
            throw new Exception('Não foi possível buscar os dados do pedido para o histórico.');
        }

        $pedido = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPedido));
        mysqli_stmt_close($stmtPedido);

        if (!$pedido) {
            throw new Exception('Pedido não encontrado ao registrar o histórico.');
        }

        $sqlComponentes = "
            SELECT
                pc.IDCOMP,
                COALESCE(c.NOME, CONCAT('Componente #', pc.IDCOMP)) AS NOME,
                pc.QUANTIDADE
            FROM PEDIDO_COMP pc
            LEFT JOIN COMPONENTE c ON c.IDCOMP = pc.IDCOMP
            WHERE pc.IDPEDIDO = ?
            ORDER BY NOME
        ";

        $stmtComponentes = mysqli_prepare($conexao, $sqlComponentes);
        if (!$stmtComponentes) {
            throw new Exception('Não foi possível preparar a leitura dos componentes para o histórico.');
        }

        mysqli_stmt_bind_param($stmtComponentes, 'i', $idPedido);
        if (!mysqli_stmt_execute($stmtComponentes)) {
            mysqli_stmt_close($stmtComponentes);
            throw new Exception('Não foi possível buscar os componentes para o histórico.');
        }

        $componentes = [];
        $resultadoComponentes = mysqli_stmt_get_result($stmtComponentes);
        while ($componente = mysqli_fetch_assoc($resultadoComponentes)) {
            $componentes[] = [
                'id' => (int)$componente['IDCOMP'],
                'nome' => (string)$componente['NOME'],
                'quantidade' => (int)$componente['QUANTIDADE'],
            ];
        }
        mysqli_stmt_close($stmtComponentes);

        $dados = [
            'usuario' => [
                'id' => (int)$pedido['IDUSER'],
                'nome' => (string)$pedido['NOME'],
                'email' => (string)$pedido['EMAIL'],
                'telefone' => (string)($pedido['TELEFONE'] ?? ''),
            ],
            'datas' => [
                'pedido' => $pedido['DATA_PEDIDO'],
                'retirada' => $pedido['DATA_RETIRADA'],
                'devolucao_prevista' => $pedido['DATA_PREVIADEV'],
                'devolucao_real' => $pedido['DATA_DEVOLUCAO'],
            ],
            'justificativa' => (string)($pedido['JUSTIFICATIVA'] ?? ''),
            'observacoes' => (string)($pedido['OBSERVACOES'] ?? ''),
            'componentes' => $componentes,
        ];

        $dadosJson = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($dadosJson === false) {
            throw new Exception('Não foi possível converter os dados do pedido para o histórico.');
        }

        $status = (string)$pedido['STATUSPEDIDO'];
        $sqlInsert = "
            INSERT INTO HISTORICO_PEDIDO
                (IDPEDIDO, STATUSPEDIDO, EVENTO, RESPONSAVEL, DESCRICAO, DADOS_JSON)
            VALUES (?, ?, ?, ?, ?, ?)
        ";

        $stmtInsert = mysqli_prepare($conexao, $sqlInsert);
        if (!$stmtInsert) {
            throw new Exception('Não foi possível preparar a gravação do histórico do pedido.');
        }

        mysqli_stmt_bind_param(
            $stmtInsert,
            'isssss',
            $idPedido,
            $status,
            $evento,
            $responsavel,
            $descricao,
            $dadosJson
        );

        if (!mysqli_stmt_execute($stmtInsert)) {
            mysqli_stmt_close($stmtInsert);
            throw new Exception('Não foi possível gravar o histórico do pedido.');
        }

        mysqli_stmt_close($stmtInsert);
    }
}

if (!function_exists('garantirHistoricoInicialPedido')) {
    function garantirHistoricoInicialPedido(mysqli $conexao, int $idPedido): void {
        $stmt = mysqli_prepare(
            $conexao,
            'SELECT COUNT(*) AS TOTAL FROM HISTORICO_PEDIDO WHERE IDPEDIDO = ?'
        );
        if (!$stmt) {
            throw new Exception('Não foi possível verificar o histórico existente do pedido.');
        }

        mysqli_stmt_bind_param($stmt, 'i', $idPedido);
        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            throw new Exception('Não foi possível verificar o histórico existente do pedido.');
        }

        $linha = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ((int)($linha['TOTAL'] ?? 0) === 0) {
            registrarHistoricoPedido(
                $conexao,
                $idPedido,
                'Registro inicial',
                'Sistema',
                'Primeiro estado do pedido registrado no histórico. Os acontecimentos anteriores à ativação não podem ser reconstruídos automaticamente.'
            );
        }
    }
}
