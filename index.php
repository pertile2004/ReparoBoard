<?php
/**
 * ReparoBoard — Kanban de Manutenção Doméstica
 * Página principal: monta a estrutura HTML; toda a interação (CRUD, drag-and-drop,
 * gráficos, validação, tema) é feita via JS chamando api.php.
 */
require_once __DIR__ . '/config/db.php';
db(); // garante criação automática do schema na primeira visita
$driver = dbDriver();
?>
<!DOCTYPE html>
<html lang="pt-BR" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="ReparoBoard — gerencie reparos domésticos com prioridades, custos e prazos em um kanban.">
    <title>ReparoBoard — Kanban de Manutenção Doméstica</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: time() ?>">
    <link rel="icon" href="data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'><text y='52' font-size='52'>🛠️</text></svg>">
</head>
<body>

<header class="topbar">
    <div class="brand">
        <div class="brand-mark">
            <svg viewBox="0 0 32 32" aria-hidden="true">
                <path fill="currentColor" d="M22 4l-6 6 6 6 6-6-2-2-3 3-2-2 3-3-2-2zM4 26l10-10 4 4L8 30l-4-4z"/>
            </svg>
        </div>
        <div>
            <h1>ReparoBoard</h1>
            <p class="brand-sub">Manutenção doméstica com cara de software de verdade</p>
        </div>
    </div>

    <div class="topbar-actions">
        <div class="search-wrap">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M21 20l-5.6-5.6a8 8 0 1 0-1.4 1.4L20 21l1-1zM4 10a6 6 0 1 1 12 0 6 6 0 0 1-12 0z"/></svg>
            <input id="busca" type="search" placeholder="Buscar tarefa, local, responsável... (/)" aria-label="Buscar">
        </div>
        <button id="btn-tema" class="icon-btn" title="Alternar tema (T)" aria-label="Alternar tema">
            <span class="ico-sun">☀️</span>
            <span class="ico-moon">🌙</span>
        </button>
        <button id="btn-novo" class="btn btn-primary" title="Nova tarefa (N)">
            <span aria-hidden="true">＋</span> Nova tarefa
        </button>
    </div>
</header>

<main class="container">

    <section class="dashboard" aria-label="Indicadores">
        <article class="card stat-card stat-total">
            <div class="stat-label">Total de tarefas</div>
            <div class="stat-value" data-stat="total">0</div>
            <div class="stat-foot">
                <div class="progress" aria-label="Progresso de conclusão">
                    <div class="progress-bar" data-stat="progresso-bar" style="width:0%"></div>
                </div>
                <span data-stat="progresso">0%</span> concluído
            </div>
        </article>
        <article class="card stat-card stat-pend">
            <div class="stat-label">Pendentes</div>
            <div class="stat-value" data-stat="pendentes">0</div>
            <div class="stat-foot"><span data-stat="atrasadas">0</span> atrasadas</div>
        </article>
        <article class="card stat-card stat-ok">
            <div class="stat-label">Concluídas</div>
            <div class="stat-value" data-stat="concluidas">0</div>
            <div class="stat-foot">tarefas finalizadas</div>
        </article>
        <article class="card stat-card stat-cost">
            <div class="stat-label">Custo gasto / estimado</div>
            <div class="stat-value">
                <span data-stat="custo-real">R$ 0</span>
                <small>/ <span data-stat="custo-est">R$ 0</span></small>
            </div>
            <div class="stat-foot">soma de todas as tarefas</div>
        </article>
    </section>

    <section class="filters" aria-label="Filtros">
        <div class="filter-group">
            <label for="f-categoria">Categoria</label>
            <select id="f-categoria">
                <option value="">Todas</option>
                <option value="eletrica">⚡ Elétrica</option>
                <option value="hidraulica">💧 Hidráulica</option>
                <option value="pintura">🎨 Pintura</option>
                <option value="jardinagem">🌿 Jardinagem</option>
                <option value="moveis">🪑 Móveis</option>
                <option value="eletrodomesticos">🔌 Eletrodomésticos</option>
                <option value="estrutural">🧱 Estrutural</option>
                <option value="limpeza">🧽 Limpeza</option>
                <option value="outros">📦 Outros</option>
            </select>
        </div>
        <div class="filter-group">
            <label for="f-prioridade">Prioridade</label>
            <select id="f-prioridade">
                <option value="">Todas</option>
                <option value="urgente">🔥 Urgente</option>
                <option value="alta">🔴 Alta</option>
                <option value="media">🟡 Média</option>
                <option value="baixa">🟢 Baixa</option>
            </select>
        </div>
        <div class="filter-group filter-toggle">
            <label><input type="checkbox" id="f-atrasadas"> Apenas atrasadas</label>
        </div>
        <div class="filter-group filter-spacer"></div>
        <div class="filter-group">
            <button id="btn-seed" class="btn btn-ghost" title="Popular com dados de exemplo">📦 Carregar demo</button>
            <button id="btn-export" class="btn btn-ghost" title="Exportar JSON">⬇️ Exportar</button>
            <button id="btn-limpar" class="btn btn-ghost btn-danger-ghost" title="Apagar todas as tarefas">🗑️ Limpar</button>
        </div>
    </section>

    <section class="kanban" aria-label="Quadro Kanban">
        <?php
        $colunas = [
            'a_fazer'      => ['A fazer',          '📋'],
            'em_andamento' => ['Em andamento',     '🔧'],
            'aguardando'   => ['Aguardando peças', '⏳'],
            'concluido'    => ['Concluído',        '✅'],
        ];
        foreach ($colunas as $key => [$titulo, $emoji]) :
        ?>
        <div class="col" data-status="<?= htmlspecialchars($key) ?>">
            <header class="col-head">
                <h2><span aria-hidden="true"><?= $emoji ?></span> <?= htmlspecialchars($titulo) ?></h2>
                <span class="col-count" data-col-count="<?= htmlspecialchars($key) ?>">0</span>
            </header>
            <div class="col-list" data-droplist="<?= htmlspecialchars($key) ?>">
                <div class="empty">Sem tarefas aqui ainda.</div>
            </div>
        </div>
        <?php endforeach; ?>
    </section>

    <section class="charts" aria-label="Gráficos">
        <article class="card">
            <h3>Tarefas por categoria</h3>
            <div id="chart-categoria" class="bars" role="img" aria-label="Gráfico de barras por categoria"></div>
        </article>
        <article class="card">
            <h3>Distribuição por prioridade</h3>
            <div id="chart-prioridade" class="bars" role="img" aria-label="Gráfico de barras por prioridade"></div>
        </article>
    </section>

    <footer class="page-foot">
        <div>
            ReparoBoard · Trabalho de IA aplicada · Banco em uso:
            <strong><?= htmlspecialchars(strtoupper($driver)) ?></strong>
        </div>
        <div class="hotkeys">
            <kbd>N</kbd> nova · <kbd>/</kbd> buscar · <kbd>T</kbd> tema · <kbd>Esc</kbd> fechar
        </div>
    </footer>
</main>

<!-- Modal de Tarefa -->
<div class="modal" id="modal-tarefa" hidden aria-hidden="true" role="dialog" aria-labelledby="modal-titulo">
    <div class="modal-backdrop" data-close></div>
    <div class="modal-card" role="document">
        <header class="modal-head">
            <h2 id="modal-titulo">Nova tarefa</h2>
            <button class="icon-btn" data-close aria-label="Fechar">✕</button>
        </header>
        <form id="form-tarefa" novalidate>
            <input type="hidden" name="id" id="f-id">

            <div class="row">
                <div class="field field-full">
                    <label for="f-titulo">Título <span class="req">*</span></label>
                    <input id="f-titulo" name="titulo" type="text" maxlength="120" required minlength="3"
                           placeholder="Ex.: Trocar resistência do chuveiro">
                    <small class="err" data-err="titulo"></small>
                </div>
            </div>

            <div class="row">
                <div class="field field-full">
                    <label for="f-descricao">Descrição</label>
                    <textarea id="f-descricao" name="descricao" rows="3" maxlength="2000"
                              placeholder="Detalhes do reparo, peças, observações..."></textarea>
                    <small class="err" data-err="descricao"></small>
                </div>
            </div>

            <div class="row">
                <div class="field">
                    <label for="f-categoria-form">Categoria</label>
                    <select id="f-categoria-form" name="categoria">
                        <option value="eletrica">⚡ Elétrica</option>
                        <option value="hidraulica">💧 Hidráulica</option>
                        <option value="pintura">🎨 Pintura</option>
                        <option value="jardinagem">🌿 Jardinagem</option>
                        <option value="moveis">🪑 Móveis</option>
                        <option value="eletrodomesticos">🔌 Eletrodomésticos</option>
                        <option value="estrutural">🧱 Estrutural</option>
                        <option value="limpeza">🧽 Limpeza</option>
                        <option value="outros" selected>📦 Outros</option>
                    </select>
                </div>
                <div class="field">
                    <label for="f-prioridade-form">Prioridade</label>
                    <select id="f-prioridade-form" name="prioridade">
                        <option value="baixa">🟢 Baixa</option>
                        <option value="media" selected>🟡 Média</option>
                        <option value="alta">🔴 Alta</option>
                        <option value="urgente">🔥 Urgente</option>
                    </select>
                </div>
                <div class="field">
                    <label for="f-status-form">Status</label>
                    <select id="f-status-form" name="status">
                        <option value="a_fazer" selected>📋 A fazer</option>
                        <option value="em_andamento">🔧 Em andamento</option>
                        <option value="aguardando">⏳ Aguardando peças</option>
                        <option value="concluido">✅ Concluído</option>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="field">
                    <label for="f-local">Local</label>
                    <input id="f-local" name="local" type="text" maxlength="80" placeholder="Cozinha, banheiro, quintal...">
                    <small class="err" data-err="local"></small>
                </div>
                <div class="field">
                    <label for="f-responsavel">Responsável</label>
                    <input id="f-responsavel" name="responsavel" type="text" maxlength="80" placeholder="Eu, encanador, eletricista...">
                    <small class="err" data-err="responsavel"></small>
                </div>
                <div class="field">
                    <label for="f-prazo">Prazo</label>
                    <input id="f-prazo" name="data_prazo" type="date">
                    <small class="err" data-err="data_prazo"></small>
                </div>
            </div>

            <div class="row">
                <div class="field">
                    <label for="f-custo-est">Custo estimado (R$)</label>
                    <input id="f-custo-est" name="custo_estimado" type="number" min="0" step="0.01" value="0">
                    <small class="err" data-err="custo_estimado"></small>
                </div>
                <div class="field">
                    <label for="f-custo-real">Custo real (R$)</label>
                    <input id="f-custo-real" name="custo_real" type="number" min="0" step="0.01" value="0">
                    <small class="err" data-err="custo_real"></small>
                </div>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary" id="btn-salvar">Salvar tarefa</button>
            </footer>
        </form>
    </div>
</div>

<!-- Modal de Confirmação -->
<div class="modal" id="modal-confirm" hidden aria-hidden="true" role="alertdialog">
    <div class="modal-backdrop" data-close></div>
    <div class="modal-card modal-sm" role="document">
        <header class="modal-head">
            <h2 id="confirm-titulo">Confirmar?</h2>
        </header>
        <p id="confirm-mensagem" class="confirm-msg">Tem certeza?</p>
        <footer class="modal-foot">
            <button type="button" class="btn btn-ghost" data-close>Cancelar</button>
            <button type="button" class="btn btn-danger" id="confirm-ok">Confirmar</button>
        </footer>
    </div>
</div>

<!-- Container de toasts -->
<div id="toasts" class="toasts" aria-live="polite" aria-atomic="true"></div>

<!-- Template de card -->
<template id="tpl-card">
    <article class="task" draggable="true" tabindex="0">
        <div class="task-head">
            <span class="badge cat" data-field="categoria"></span>
            <span class="badge prio" data-field="prioridade"></span>
        </div>
        <h4 class="task-title" data-field="titulo"></h4>
        <p class="task-desc" data-field="descricao"></p>
        <div class="task-meta">
            <span class="meta-item meta-local" data-field="local"></span>
            <span class="meta-item meta-resp" data-field="responsavel"></span>
        </div>
        <div class="task-foot">
            <span class="meta-item meta-prazo" data-field="prazo"></span>
            <span class="meta-item meta-custo" data-field="custo"></span>
        </div>
        <div class="task-actions">
            <button class="icon-btn" data-edit title="Editar">✏️</button>
            <button class="icon-btn" data-del title="Excluir">🗑️</button>
        </div>
    </article>
</template>

<script src="assets/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?: time() ?>"></script>
</body>
</html>
