<?php
/**
 * API JSON da aplicação ReparoBoard.
 *
 * Roteamento simples por ?action=...
 *  GET  ?action=listar
 *  GET  ?action=stats
 *  POST ?action=criar          (JSON body)
 *  POST ?action=atualizar&id=  (JSON body)
 *  POST ?action=mover&id=      (JSON body: {status, posicao})
 *  POST ?action=excluir&id=
 *  POST ?action=seed           (popula com dados demo)
 *  POST ?action=limpar         (apaga tudo)
 *  GET  ?action=exportar       (JSON download)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    switch ($action) {
        case 'listar':       handleListar(); break;
        case 'stats':        handleStats(); break;
        case 'criar':        requireMethod('POST'); handleCriar(); break;
        case 'atualizar':    requireMethod('POST'); handleAtualizar(); break;
        case 'mover':        requireMethod('POST'); handleMover(); break;
        case 'excluir':      requireMethod('POST'); handleExcluir(); break;
        case 'seed':         requireMethod('POST'); handleSeed(); break;
        case 'limpar':       requireMethod('POST'); handleLimpar(); break;
        case 'exportar':     handleExportar(); break;
        default:
            jsonError('Ação desconhecida.', 404);
    }
} catch (Throwable $e) {
    error_log('[ReparoBoard API] ' . $e->getMessage());
    jsonError('Erro interno: ' . $e->getMessage(), 500);
}

function requireMethod(string $expected): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $expected) {
        jsonError('Método não permitido.', 405);
    }
}

function tarefaRowOut(array $r): array
{
    $r['id']             = (int)$r['id'];
    $r['custo_estimado'] = (float)$r['custo_estimado'];
    $r['custo_real']     = (float)$r['custo_real'];
    $r['posicao']        = (int)$r['posicao'];
    return $r;
}

function handleListar(): void
{
    $stmt = db()->query(
        'SELECT * FROM tarefas ORDER BY status, posicao ASC, id ASC'
    );
    $rows = array_map('tarefaRowOut', $stmt->fetchAll());
    jsonResponse(['ok' => true, 'tarefas' => $rows]);
}

function handleCriar(): void
{
    $body = readJsonBody();
    [$dados, $erros] = validateTarefa($body, false);
    if ($erros) {
        jsonError('Há campos inválidos.', 422, $erros);
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT COALESCE(MAX(posicao), -1) + 1 AS p FROM tarefas WHERE status = :s'
    );
    $stmt->execute([':s' => $dados['status']]);
    $posicao = (int)($stmt->fetch()['p'] ?? 0);

    $sql = 'INSERT INTO tarefas
        (titulo, descricao, categoria, prioridade, status, local, responsavel,
         custo_estimado, custo_real, data_prazo, data_conclusao, posicao)
        VALUES
        (:titulo, :descricao, :categoria, :prioridade, :status, :local, :responsavel,
         :custo_estimado, :custo_real, :data_prazo, :data_conclusao, :posicao)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':titulo'         => $dados['titulo'],
        ':descricao'      => $dados['descricao'],
        ':categoria'      => $dados['categoria'],
        ':prioridade'     => $dados['prioridade'],
        ':status'         => $dados['status'],
        ':local'          => $dados['local'],
        ':responsavel'    => $dados['responsavel'],
        ':custo_estimado' => $dados['custo_estimado'],
        ':custo_real'     => $dados['custo_real'],
        ':data_prazo'     => $dados['data_prazo'],
        ':data_conclusao' => $dados['data_conclusao'],
        ':posicao'        => $posicao,
    ]);
    $id = (int)$pdo->lastInsertId();

    $tarefa = $pdo->prepare('SELECT * FROM tarefas WHERE id = :id');
    $tarefa->execute([':id' => $id]);
    jsonResponse(['ok' => true, 'tarefa' => tarefaRowOut($tarefa->fetch())], 201);
}

function handleAtualizar(): void
{
    $id = safeId($_GET['id'] ?? null);
    if ($id === null) jsonError('ID inválido.', 400);

    $body = readJsonBody();
    [$dados, $erros] = validateTarefa($body, true);
    if ($erros) {
        jsonError('Há campos inválidos.', 422, $erros);
    }

    $pdo = db();
    $existe = $pdo->prepare('SELECT id, status FROM tarefas WHERE id = :id');
    $existe->execute([':id' => $id]);
    $antes = $existe->fetch();
    if (!$antes) jsonError('Tarefa não encontrada.', 404);

    $sql = 'UPDATE tarefas SET
                titulo=:titulo, descricao=:descricao, categoria=:categoria,
                prioridade=:prioridade, status=:status, local=:local,
                responsavel=:responsavel, custo_estimado=:custo_estimado,
                custo_real=:custo_real, data_prazo=:data_prazo,
                data_conclusao=:data_conclusao
            WHERE id=:id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':titulo'         => $dados['titulo'],
        ':descricao'      => $dados['descricao'],
        ':categoria'      => $dados['categoria'],
        ':prioridade'     => $dados['prioridade'],
        ':status'         => $dados['status'],
        ':local'          => $dados['local'],
        ':responsavel'    => $dados['responsavel'],
        ':custo_estimado' => $dados['custo_estimado'],
        ':custo_real'     => $dados['custo_real'],
        ':data_prazo'     => $dados['data_prazo'],
        ':data_conclusao' => $dados['data_conclusao'],
        ':id'             => $id,
    ]);

    $tarefa = $pdo->prepare('SELECT * FROM tarefas WHERE id = :id');
    $tarefa->execute([':id' => $id]);
    jsonResponse(['ok' => true, 'tarefa' => tarefaRowOut($tarefa->fetch())]);
}

function handleMover(): void
{
    $id = safeId($_GET['id'] ?? null);
    if ($id === null) jsonError('ID inválido.', 400);

    $body  = readJsonBody();
    $novoStatus = strtolower(trim((string)($body['status'] ?? '')));
    if (!in_array($novoStatus, STATUS_VALIDOS, true)) {
        jsonError('Status inválido.', 422);
    }
    $posicao = isset($body['posicao']) && is_numeric($body['posicao'])
        ? max(0, (int)$body['posicao'])
        : 0;

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, status FROM tarefas WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $atual = $stmt->fetch();
    if (!$atual) jsonError('Tarefa não encontrada.', 404);

    $dataConclusao = ($novoStatus === 'concluido') ? date('Y-m-d H:i:s') : null;

    $upd = $pdo->prepare(
        'UPDATE tarefas SET status=:s, posicao=:p, data_conclusao=:dc WHERE id=:id'
    );
    $upd->execute([
        ':s'  => $novoStatus,
        ':p'  => $posicao,
        ':dc' => $dataConclusao,
        ':id' => $id,
    ]);

    jsonResponse(['ok' => true]);
}

function handleExcluir(): void
{
    $id = safeId($_GET['id'] ?? null);
    if ($id === null) jsonError('ID inválido.', 400);

    $stmt = db()->prepare('DELETE FROM tarefas WHERE id = :id');
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() === 0) {
        jsonError('Tarefa não encontrada.', 404);
    }
    jsonResponse(['ok' => true]);
}

function handleStats(): void
{
    $pdo = db();
    $total      = (int)$pdo->query('SELECT COUNT(*) FROM tarefas')->fetchColumn();
    $concluidas = (int)$pdo->query("SELECT COUNT(*) FROM tarefas WHERE status='concluido'")->fetchColumn();
    $custoEst   = (float)$pdo->query('SELECT COALESCE(SUM(custo_estimado),0) FROM tarefas')->fetchColumn();
    $custoReal  = (float)$pdo->query('SELECT COALESCE(SUM(custo_real),0) FROM tarefas')->fetchColumn();

    $porStatus = $pdo->query(
        'SELECT status, COUNT(*) AS qtd FROM tarefas GROUP BY status'
    )->fetchAll();
    $porCategoria = $pdo->query(
        'SELECT categoria, COUNT(*) AS qtd, COALESCE(SUM(custo_real),0) AS custo
         FROM tarefas GROUP BY categoria ORDER BY qtd DESC'
    )->fetchAll();
    $porPrioridade = $pdo->query(
        'SELECT prioridade, COUNT(*) AS qtd FROM tarefas GROUP BY prioridade'
    )->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM tarefas WHERE data_prazo IS NOT NULL
         AND data_prazo < :hoje AND status <> 'concluido'"
    );
    $stmt->execute([':hoje' => date('Y-m-d')]);
    $atrasadas = (int)$stmt->fetchColumn();

    jsonResponse([
        'ok' => true,
        'stats' => [
            'total'           => $total,
            'concluidas'      => $concluidas,
            'pendentes'       => $total - $concluidas,
            'atrasadas'       => $atrasadas,
            'custo_estimado'  => round($custoEst, 2),
            'custo_real'      => round($custoReal, 2),
            'progresso'       => $total > 0 ? round($concluidas / $total * 100, 1) : 0,
            'por_status'      => $porStatus,
            'por_categoria'   => $porCategoria,
            'por_prioridade'  => $porPrioridade,
        ],
    ]);
}

function handleSeed(): void
{
    $pdo = db();
    $existe = (int)$pdo->query('SELECT COUNT(*) FROM tarefas')->fetchColumn();
    if ($existe > 0) {
        jsonError('Banco já possui dados. Use "Limpar" antes de popular.', 409);
    }

    $hoje = new DateTime();
    $demo = [
        ['Trocar resistência do chuveiro', 'Resistência queimou — fio 4mm já comprado.', 'eletrica',        'urgente', 'a_fazer',       'Banheiro suíte', 'Pai',     65.00,  0.00,  '+2 days'],
        ['Vazamento na pia da cozinha',    'Sifão antigo, gotejando há dias.',           'hidraulica',      'alta',    'em_andamento',  'Cozinha',        'Encanador','120.00','40.00','+1 days'],
        ['Pintar parede da sala',          'Lavar parede, lixar e aplicar 2 demãos.',    'pintura',         'media',   'aguardando',    'Sala',           'Eu',     280.00, 80.00, '+10 days'],
        ['Podar a mangueira do quintal',   'Galhos encostando no telhado.',              'jardinagem',      'baixa',   'a_fazer',       'Quintal',        'Eu',      0.00,   0.00, '+14 days'],
        ['Apertar parafusos do guarda-roupa','Porta esquerda balança ao abrir.',         'moveis',          'baixa',   'concluido',     'Quarto',         'Eu',      0.00,   0.00, '-3 days'],
        ['Trocar a borracha da geladeira', 'Geladeira não está vedando direito.',        'eletrodomesticos','alta',    'aguardando',    'Cozinha',        'Pai',    180.00,  0.00, '+5 days'],
        ['Concertar rachadura na varanda', 'Pequena rachadura no piso da varanda.',      'estrutural',      'media',   'a_fazer',       'Varanda',        'Pedreiro',95.00,  0.00, '+20 days'],
        ['Limpeza do reservatório',        'Limpeza semestral da caixa d\'água.',        'limpeza',         'media',   'concluido',     'Telhado',        'Empresa', 250.00, 250.00,'-15 days'],
        ['Trocar lâmpada do corredor',     'LED queimada.',                              'eletrica',        'baixa',   'concluido',     'Corredor',       'Eu',      18.00,  18.00,'-1 days'],
        ['Reparar tomada solta da varanda', 'Tomada saindo da parede, perigoso.',        'eletrica',        'urgente', 'em_andamento',  'Varanda',        'Eu',      25.00,  10.00,'+0 days'],
    ];

    $sql = 'INSERT INTO tarefas
        (titulo, descricao, categoria, prioridade, status, local, responsavel,
         custo_estimado, custo_real, data_prazo, data_conclusao, posicao)
        VALUES
        (:titulo, :descricao, :categoria, :prioridade, :status, :local, :responsavel,
         :custo_estimado, :custo_real, :data_prazo, :data_conclusao, :posicao)';
    $stmt = $pdo->prepare($sql);

    $contadores = ['a_fazer' => 0, 'em_andamento' => 0, 'aguardando' => 0, 'concluido' => 0];

    foreach ($demo as $d) {
        $prazo = (clone $hoje)->modify($d[9])->format('Y-m-d');
        $conclusao = ($d[4] === 'concluido') ? (clone $hoje)->modify($d[9])->format('Y-m-d H:i:s') : null;
        $stmt->execute([
            ':titulo'         => $d[0],
            ':descricao'      => $d[1],
            ':categoria'      => $d[2],
            ':prioridade'     => $d[3],
            ':status'         => $d[4],
            ':local'          => $d[5],
            ':responsavel'    => $d[6],
            ':custo_estimado' => $d[7],
            ':custo_real'     => $d[8],
            ':data_prazo'     => $prazo,
            ':data_conclusao' => $conclusao,
            ':posicao'        => $contadores[$d[4]]++,
        ]);
    }

    jsonResponse(['ok' => true, 'inseridas' => count($demo)]);
}

function handleLimpar(): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM tarefas');
    if (dbDriver() === 'sqlite') {
        $pdo->exec("DELETE FROM sqlite_sequence WHERE name='tarefas'");
    } else {
        $pdo->exec('ALTER TABLE tarefas AUTO_INCREMENT = 1');
    }
    jsonResponse(['ok' => true]);
}

function handleExportar(): void
{
    $rows = array_map('tarefaRowOut', db()->query('SELECT * FROM tarefas ORDER BY id')->fetchAll());
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="reparoboard-export-' . date('Y-m-d') . '.json"');
    echo json_encode([
        'exportado_em' => date('c'),
        'total'        => count($rows),
        'tarefas'      => $rows,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
