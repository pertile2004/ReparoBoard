/**
 * ReparoBoard - app.js
 * Frontend vanilla JS: CRUD via fetch, drag-and-drop, gráficos SVG,
 * validação no cliente, tema, toasts e atalhos de teclado.
 */
(() => {
'use strict';

// ----- Configuração / catálogos -----
const API = 'api.php';
const CATEGORIAS = {
    eletrica:        { label: 'Elétrica',          emoji: '⚡', cor: '#f59e0b' },
    hidraulica:      { label: 'Hidráulica',        emoji: '💧', cor: '#06b6d4' },
    pintura:         { label: 'Pintura',           emoji: '🎨', cor: '#ec4899' },
    jardinagem:      { label: 'Jardinagem',        emoji: '🌿', cor: '#22c55e' },
    moveis:          { label: 'Móveis',            emoji: '🪑', cor: '#a78bfa' },
    eletrodomesticos:{ label: 'Eletrodomésticos',  emoji: '🔌', cor: '#14b8a6' },
    estrutural:      { label: 'Estrutural',        emoji: '🧱', cor: '#94a3b8' },
    limpeza:         { label: 'Limpeza',           emoji: '🧽', cor: '#38bdf8' },
    outros:          { label: 'Outros',            emoji: '📦', cor: '#64748b' },
};
const PRIORIDADES = {
    baixa:   { label: 'Baixa',   emoji: '🟢', cor: '#10b981' },
    media:   { label: 'Média',   emoji: '🟡', cor: '#f59e0b' },
    alta:    { label: 'Alta',    emoji: '🔴', cor: '#ef4444' },
    urgente: { label: 'Urgente', emoji: '🔥', cor: '#f43f5e' },
};

// ----- Estado -----
const state = {
    tarefas: [],
    filtros: { busca: '', categoria: '', prioridade: '', atrasadas: false },
    edicaoId: null,
};

// ----- Utilitários -----
const $  = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

const fmtMoeda = (v) =>
    Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 2 });

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function diasAte(dataStr) {
    if (!dataStr) return null;
    const hoje = new Date(); hoje.setHours(0,0,0,0);
    const alvo = new Date(dataStr + 'T00:00:00');
    return Math.round((alvo - hoje) / 86400000);
}

function rotuloPrazo(dataStr) {
    if (!dataStr) return '';
    const d = diasAte(dataStr);
    if (d === null) return '';
    if (d < 0)  return { txt: `atrasada há ${Math.abs(d)}d`, cls: 'atrasada' };
    if (d === 0) return { txt: 'vence hoje', cls: 'hoje' };
    if (d === 1) return { txt: 'vence amanhã', cls: 'hoje' };
    if (d <= 7)  return { txt: `vence em ${d}d`, cls: '' };
    return { txt: new Date(dataStr + 'T00:00:00').toLocaleDateString('pt-BR'), cls: '' };
}

// ----- API client -----
async function api(action, { method = 'GET', body, query = {} } = {}) {
    const url = new URL(API, location.href);
    url.searchParams.set('action', action);
    Object.entries(query).forEach(([k, v]) => url.searchParams.set(k, v));

    const opts = { method, headers: {} };
    if (body !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
    }
    const res = await fetch(url, opts);
    let data = null;
    try { data = await res.json(); } catch { /* ignora */ }
    if (!res.ok || (data && data.ok === false)) {
        const err = new Error(data?.erro || `Erro HTTP ${res.status}`);
        err.status = res.status;
        err.detalhes = data?.detalhes || {};
        throw err;
    }
    return data;
}

// ----- Toasts -----
function toast(msg, tipo = 'info', tempo = 3200) {
    const cont = $('#toasts');
    const el = document.createElement('div');
    el.className = `toast ${tipo}`;
    el.textContent = msg;
    cont.appendChild(el);
    setTimeout(() => {
        el.classList.add('fade-out');
        el.addEventListener('animationend', () => el.remove(), { once: true });
    }, tempo);
}

// ----- Modais -----
function abrirModal(id) {
    const m = $(id);
    m.hidden = false;
    m.setAttribute('aria-hidden', 'false');
    setTimeout(() => $('input, select, textarea, button', m)?.focus(), 50);
}
function fecharModal(id) {
    const m = $(id);
    m.hidden = true;
    m.setAttribute('aria-hidden', 'true');
}

document.addEventListener('click', (e) => {
    const closer = e.target.closest('[data-close]');
    if (closer) {
        const m = closer.closest('.modal');
        if (m) fecharModal('#' + m.id);
    }
});

let confirmCallback = null;
function confirmar({ titulo, mensagem, okLabel = 'Confirmar', perigo = true }) {
    return new Promise((resolve) => {
        $('#confirm-titulo').textContent = titulo;
        $('#confirm-mensagem').textContent = mensagem;
        const btn = $('#confirm-ok');
        btn.textContent = okLabel;
        btn.classList.toggle('btn-danger', perigo);
        btn.classList.toggle('btn-primary', !perigo);
        confirmCallback = (ok) => {
            fecharModal('#modal-confirm');
            resolve(ok);
        };
        abrirModal('#modal-confirm');
    });
}
$('#confirm-ok').addEventListener('click', () => confirmCallback?.(true));
$('#modal-confirm').addEventListener('click', (e) => {
    if (e.target.matches('[data-close]')) confirmCallback?.(false);
});

// ----- Tema -----
function aplicarTema(tema) {
    document.documentElement.dataset.theme = tema;
    try { localStorage.setItem('reparoboard.tema', tema); } catch {}
}
(() => {
    let salvo = null;
    try { salvo = localStorage.getItem('reparoboard.tema'); } catch {}
    if (salvo === 'light' || salvo === 'dark') aplicarTema(salvo);
})();
$('#btn-tema').addEventListener('click', () => {
    const atual = document.documentElement.dataset.theme;
    aplicarTema(atual === 'dark' ? 'light' : 'dark');
});

// ----- Render: cards -----
function montarCard(t) {
    const tpl = $('#tpl-card').content.cloneNode(true);
    const art = tpl.querySelector('.task');
    art.dataset.id = t.id;
    art.dataset.prioridade = t.prioridade;

    const cat = CATEGORIAS[t.categoria] || CATEGORIAS.outros;
    const prio = PRIORIDADES[t.prioridade] || PRIORIDADES.media;

    const elCat = art.querySelector('[data-field="categoria"]');
    elCat.textContent = `${cat.emoji} ${cat.label}`;
    elCat.style.setProperty('--cat-c', cat.cor);

    const elPrio = art.querySelector('[data-field="prioridade"]');
    elPrio.textContent = `${prio.emoji} ${prio.label}`;
    elPrio.style.setProperty('--prio-c', prio.cor);

    art.querySelector('[data-field="titulo"]').textContent = t.titulo;
    art.querySelector('[data-field="descricao"]').textContent = t.descricao || '';
    art.querySelector('[data-field="local"]').textContent = t.local || '';
    art.querySelector('[data-field="responsavel"]').textContent = t.responsavel || '';

    const elPrazo = art.querySelector('[data-field="prazo"]');
    const prz = t.data_prazo && t.status !== 'concluido' ? rotuloPrazo(t.data_prazo) : null;
    if (prz) {
        elPrazo.textContent = prz.txt;
        if (prz.cls) elPrazo.classList.add(prz.cls);
    } else if (t.data_prazo) {
        elPrazo.textContent = new Date(t.data_prazo + 'T00:00:00').toLocaleDateString('pt-BR');
    } else {
        elPrazo.textContent = '';
    }

    const custo = (t.custo_real || 0) > 0 ? t.custo_real : t.custo_estimado;
    const elCusto = art.querySelector('[data-field="custo"]');
    elCusto.textContent = custo > 0
        ? fmtMoeda(custo) + ((t.custo_real || 0) > 0 ? '' : ' (est.)')
        : '';

    art.querySelector('[data-edit]').addEventListener('click', (e) => {
        e.stopPropagation(); abrirEdicao(t.id);
    });
    art.querySelector('[data-del]').addEventListener('click', async (e) => {
        e.stopPropagation();
        if (await confirmar({
            titulo: 'Excluir tarefa',
            mensagem: `Excluir "${t.titulo}"? Esta ação não pode ser desfeita.`,
            okLabel: 'Excluir',
        })) excluir(t.id);
    });
    art.addEventListener('dblclick', () => abrirEdicao(t.id));
    art.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') abrirEdicao(t.id);
        if (e.key === 'Delete') $('[data-del]', art).click();
    });

    setupDragOnCard(art);
    return art;
}

// ----- Render: kanban -----
function passaFiltro(t) {
    const f = state.filtros;
    if (f.categoria && t.categoria !== f.categoria) return false;
    if (f.prioridade && t.prioridade !== f.prioridade) return false;
    if (f.atrasadas) {
        const d = diasAte(t.data_prazo);
        if (!(d !== null && d < 0 && t.status !== 'concluido')) return false;
    }
    if (f.busca) {
        const haystack = [t.titulo, t.descricao, t.local, t.responsavel]
            .join(' ').toLowerCase();
        if (!haystack.includes(f.busca.toLowerCase())) return false;
    }
    return true;
}

function renderKanban() {
    const colunas = ['a_fazer', 'em_andamento', 'aguardando', 'concluido'];
    const visiveis = state.tarefas.filter(passaFiltro);

    colunas.forEach((status) => {
        const lista = $(`[data-droplist="${status}"]`);
        const tarefasCol = visiveis
            .filter((t) => t.status === status)
            .sort((a, b) => a.posicao - b.posicao || a.id - b.id);

        lista.innerHTML = '';
        if (tarefasCol.length === 0) {
            const v = document.createElement('div');
            v.className = 'empty';
            v.textContent = 'Sem tarefas aqui ainda.';
            lista.appendChild(v);
        } else {
            tarefasCol.forEach((t) => lista.appendChild(montarCard(t)));
        }
        $(`[data-col-count="${status}"]`).textContent = tarefasCol.length;
    });
}

// ----- Render: stats / charts -----
function renderStatsLocal() {
    const total = state.tarefas.length;
    const concl = state.tarefas.filter((t) => t.status === 'concluido').length;
    const pend  = total - concl;
    const hoje = new Date(); hoje.setHours(0,0,0,0);
    const atrs = state.tarefas.filter((t) => {
        if (!t.data_prazo || t.status === 'concluido') return false;
        return new Date(t.data_prazo + 'T00:00:00') < hoje;
    }).length;
    const cReal = state.tarefas.reduce((s, t) => s + Number(t.custo_real || 0), 0);
    const cEst  = state.tarefas.reduce((s, t) => s + Number(t.custo_estimado || 0), 0);
    const prog  = total > 0 ? Math.round((concl / total) * 100) : 0;

    $('[data-stat="total"]').textContent = total;
    $('[data-stat="pendentes"]').textContent = pend;
    $('[data-stat="concluidas"]').textContent = concl;
    $('[data-stat="atrasadas"]').textContent = atrs;
    $('[data-stat="custo-real"]').textContent = fmtMoeda(cReal);
    $('[data-stat="custo-est"]').textContent = fmtMoeda(cEst);
    $('[data-stat="progresso"]').textContent = prog + '%';
    $('[data-stat="progresso-bar"]').style.width = prog + '%';

    renderCharts();
}

function renderCharts() {
    const contCat = {}, contPrio = {};
    state.tarefas.forEach((t) => {
        contCat[t.categoria] = (contCat[t.categoria] || 0) + 1;
        contPrio[t.prioridade] = (contPrio[t.prioridade] || 0) + 1;
    });

    const desenhaBarras = (host, dados, mapa) => {
        if (!host) return;
        const entradas = Object.entries(dados).sort((a, b) => b[1] - a[1]);
        const max = Math.max(1, ...entradas.map(([, v]) => v));
        host.innerHTML = '';
        if (entradas.length === 0) {
            host.innerHTML = '<div class="empty" style="margin:0">Sem dados ainda.</div>';
            return;
        }
        entradas.forEach(([k, v]) => {
            const info = mapa[k] || { label: k, cor: '#888', emoji: '' };
            const pct = Math.max(4, (v / max) * 100);

            const row = document.createElement('div');
            row.className = 'bar-row';

            const lbl = document.createElement('span');
            lbl.className = 'bar-label';
            lbl.textContent = `${info.emoji} ${info.label}`;

            const track = document.createElement('span');
            track.className = 'bar-track';

            const fill = document.createElement('span');
            fill.className = 'bar-fill';
            fill.style.setProperty('width', pct + '%', 'important');
            fill.style.setProperty('background', info.cor, 'important');
            fill.style.setProperty('background-image', `linear-gradient(90deg, ${info.cor}, ${info.cor})`, 'important');
            fill.style.setProperty('box-shadow', `0 0 12px ${info.cor}`, 'important');
            fill.style.setProperty('display', 'block', 'important');
            fill.style.setProperty('height', '100%', 'important');
            fill.style.setProperty('border-radius', '99px', 'important');

            track.appendChild(fill);

            const val = document.createElement('span');
            val.className = 'bar-value';
            val.textContent = v;

            row.appendChild(lbl);
            row.appendChild(track);
            row.appendChild(val);
            host.appendChild(row);
        });
    };

    desenhaBarras($('#chart-categoria'), contCat, CATEGORIAS);
    desenhaBarras($('#chart-prioridade'), contPrio, PRIORIDADES);
}

// ----- Drag and drop -----
let dragId = null;
function setupDragOnCard(card) {
    card.addEventListener('dragstart', (e) => {
        dragId = Number(card.dataset.id);
        card.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', String(dragId));
    });
    card.addEventListener('dragend', () => {
        card.classList.remove('dragging');
        dragId = null;
    });
}

$$('.col-list').forEach((lista) => {
    lista.addEventListener('dragover', (e) => {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        lista.classList.add('drag-over');
    });
    lista.addEventListener('dragleave', (e) => {
        if (e.target === lista) lista.classList.remove('drag-over');
    });
    lista.addEventListener('drop', async (e) => {
        e.preventDefault();
        lista.classList.remove('drag-over');
        const id = Number(e.dataTransfer.getData('text/plain') || dragId);
        if (!id) return;

        const novoStatus = lista.dataset.droplist;
        const tarefa = state.tarefas.find((t) => t.id === id);
        if (!tarefa) return;

        // calcula posição com base em onde soltou
        const cardsCol = $$('.task', lista).filter((c) => Number(c.dataset.id) !== id);
        const y = e.clientY;
        let posicao = cardsCol.length;
        for (let i = 0; i < cardsCol.length; i++) {
            const r = cardsCol[i].getBoundingClientRect();
            if (y < r.top + r.height / 2) { posicao = i; break; }
        }

        // otimista: atualiza local e re-renderiza
        const antes = { status: tarefa.status, posicao: tarefa.posicao };
        tarefa.status = novoStatus;
        tarefa.posicao = posicao;
        state.tarefas
            .filter((t) => t.status === novoStatus && t.id !== id)
            .sort((a, b) => a.posicao - b.posicao)
            .forEach((t, i) => { t.posicao = i >= posicao ? i + 1 : i; });
        renderKanban();
        renderStatsLocal();

        try {
            await api('mover', { method: 'POST', query: { id }, body: { status: novoStatus, posicao } });
            toast(`Movido para "${nomeStatus(novoStatus)}"`, 'success', 1800);
        } catch (err) {
            tarefa.status = antes.status;
            tarefa.posicao = antes.posicao;
            renderKanban();
            renderStatsLocal();
            toast('Falha ao mover: ' + err.message, 'error');
        }
    });
});

function nomeStatus(s) {
    return ({
        a_fazer: 'A fazer',
        em_andamento: 'Em andamento',
        aguardando: 'Aguardando peças',
        concluido: 'Concluído',
    })[s] || s;
}

// ----- Form: nova/editar -----
function limparForm() {
    const f = $('#form-tarefa');
    f.reset();
    $('#f-id').value = '';
    state.edicaoId = null;
    $$('.field', f).forEach((g) => g.classList.remove('invalid'));
    $$('[data-err]', f).forEach((e) => (e.textContent = ''));
}

function abrirNova(statusInicial = 'a_fazer') {
    limparForm();
    $('#modal-titulo').textContent = 'Nova tarefa';
    $('#f-status-form').value = statusInicial;
    abrirModal('#modal-tarefa');
}

function abrirEdicao(id) {
    const t = state.tarefas.find((x) => x.id === id);
    if (!t) return;
    limparForm();
    state.edicaoId = id;
    $('#modal-titulo').textContent = 'Editar tarefa';
    $('#f-id').value = t.id;
    $('#f-titulo').value = t.titulo || '';
    $('#f-descricao').value = t.descricao || '';
    $('#f-categoria-form').value = t.categoria || 'outros';
    $('#f-prioridade-form').value = t.prioridade || 'media';
    $('#f-status-form').value = t.status || 'a_fazer';
    $('#f-local').value = t.local || '';
    $('#f-responsavel').value = t.responsavel || '';
    $('#f-prazo').value = t.data_prazo || '';
    $('#f-custo-est').value = t.custo_estimado ?? 0;
    $('#f-custo-real').value = t.custo_real ?? 0;
    abrirModal('#modal-tarefa');
}

function validarFormCliente(dados) {
    const erros = {};
    if (!dados.titulo || dados.titulo.trim().length < 3) {
        erros.titulo = 'Mínimo de 3 caracteres.';
    } else if (dados.titulo.length > 120) {
        erros.titulo = 'Máximo 120 caracteres.';
    }
    if (dados.descricao && dados.descricao.length > 2000) {
        erros.descricao = 'Máx. 2000 caracteres.';
    }
    if (dados.local && dados.local.length > 80) {
        erros.local = 'Máx. 80 caracteres.';
    }
    if (dados.responsavel && dados.responsavel.length > 80) {
        erros.responsavel = 'Máx. 80 caracteres.';
    }
    ['custo_estimado', 'custo_real'].forEach((k) => {
        const v = Number(dados[k]);
        if (Number.isNaN(v) || v < 0) erros[k] = 'Use um valor positivo.';
        if (v > 9999999.99) erros[k] = 'Valor muito alto.';
    });
    if (dados.data_prazo && !/^\d{4}-\d{2}-\d{2}$/.test(dados.data_prazo)) {
        erros.data_prazo = 'Data inválida.';
    }
    return erros;
}

function pintarErros(erros) {
    $$('.field').forEach((f) => f.classList.remove('invalid'));
    $$('[data-err]').forEach((e) => (e.textContent = ''));
    Object.entries(erros).forEach(([campo, msg]) => {
        const slot = $(`[data-err="${campo}"]`);
        if (slot) {
            slot.textContent = msg;
            slot.closest('.field')?.classList.add('invalid');
        }
    });
}

$('#form-tarefa').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const dados = {
        titulo:        (fd.get('titulo')      || '').toString().trim(),
        descricao:     (fd.get('descricao')   || '').toString().trim(),
        categoria:     fd.get('categoria'),
        prioridade:    fd.get('prioridade'),
        status:        fd.get('status'),
        local:         (fd.get('local')        || '').toString().trim(),
        responsavel:   (fd.get('responsavel')  || '').toString().trim(),
        custo_estimado: Number(fd.get('custo_estimado') || 0),
        custo_real:    Number(fd.get('custo_real') || 0),
        data_prazo:    fd.get('data_prazo') || null,
    };

    const errosCliente = validarFormCliente(dados);
    if (Object.keys(errosCliente).length) {
        pintarErros(errosCliente);
        toast('Verifique os campos destacados.', 'warn');
        return;
    }

    const btn = $('#btn-salvar');
    btn.disabled = true; btn.textContent = 'Salvando...';
    try {
        if (state.edicaoId) {
            await api('atualizar', { method: 'POST', query: { id: state.edicaoId }, body: dados });
            toast('Tarefa atualizada!', 'success');
        } else {
            await api('criar', { method: 'POST', body: dados });
            toast('Tarefa criada!', 'success');
        }
        fecharModal('#modal-tarefa');
        await carregar();
    } catch (err) {
        if (err.status === 422 && err.detalhes) {
            pintarErros(err.detalhes);
            toast('O servidor recusou: revise os campos.', 'error');
        } else {
            toast('Erro: ' + err.message, 'error');
        }
    } finally {
        btn.disabled = false; btn.textContent = 'Salvar tarefa';
    }
});

// ----- Excluir -----
async function excluir(id) {
    try {
        await api('excluir', { method: 'POST', query: { id } });
        toast('Tarefa excluída.', 'success');
        await carregar();
    } catch (err) {
        toast('Erro ao excluir: ' + err.message, 'error');
    }
}

// ----- Filtros / busca -----
$('#busca').addEventListener('input', debounce((e) => {
    state.filtros.busca = e.target.value.trim();
    renderKanban();
}, 120));
$('#f-categoria').addEventListener('change', (e) => {
    state.filtros.categoria = e.target.value;
    renderKanban();
});
$('#f-prioridade').addEventListener('change', (e) => {
    state.filtros.prioridade = e.target.value;
    renderKanban();
});
$('#f-atrasadas').addEventListener('change', (e) => {
    state.filtros.atrasadas = e.target.checked;
    renderKanban();
});

function debounce(fn, ms) {
    let t; return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
}

// ----- Botões de ação -----
$('#btn-novo').addEventListener('click', () => abrirNova());

$('#btn-seed').addEventListener('click', async () => {
    if (state.tarefas.length > 0) {
        const ok = await confirmar({
            titulo: 'Carregar dados de exemplo',
            mensagem: 'O banco já possui tarefas. Deseja apagá-las e popular com 10 exemplos?',
            okLabel: 'Apagar e popular',
        });
        if (!ok) return;
        try { await api('limpar', { method: 'POST' }); }
        catch (err) { toast('Falha ao limpar: ' + err.message, 'error'); return; }
    }
    try {
        const r = await api('seed', { method: 'POST' });
        toast(`${r.inseridas} tarefas de exemplo carregadas!`, 'success');
        await carregar();
    } catch (err) {
        toast('Falha ao popular: ' + err.message, 'error');
    }
});

$('#btn-limpar').addEventListener('click', async () => {
    if (state.tarefas.length === 0) {
        toast('Nada a limpar.', 'info');
        return;
    }
    const ok = await confirmar({
        titulo: 'Apagar todas as tarefas',
        mensagem: 'Esta ação irá excluir TODAS as tarefas do banco. Tem certeza?',
        okLabel: 'Apagar tudo',
    });
    if (!ok) return;
    try {
        await api('limpar', { method: 'POST' });
        toast('Banco limpo.', 'success');
        await carregar();
    } catch (err) {
        toast('Erro: ' + err.message, 'error');
    }
});

$('#btn-export').addEventListener('click', () => {
    window.location.href = `${API}?action=exportar`;
});

// ----- Atalhos de teclado -----
document.addEventListener('keydown', (e) => {
    const dentroInput = ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName);

    if (e.key === 'Escape') {
        $$('.modal:not([hidden])').forEach((m) => fecharModal('#' + m.id));
        confirmCallback?.(false);
    }
    if (dentroInput) return;

    if (e.key === '/') { e.preventDefault(); $('#busca').focus(); }
    if (e.key === 'n' || e.key === 'N') { e.preventDefault(); abrirNova(); }
    if (e.key === 't' || e.key === 'T') $('#btn-tema').click();
});

// ----- Carga inicial -----
async function carregar() {
    try {
        const r = await api('listar');
        state.tarefas = r.tarefas;
        renderKanban();
        renderStatsLocal();
    } catch (err) {
        toast('Falha ao carregar: ' + err.message, 'error', 6000);
        console.error(err);
    }
}

// Boas-vindas em base vazia
async function checarVazio() {
    if (state.tarefas.length === 0) {
        toast('Painel vazio. Clique em "📦 Carregar demo" para popular com exemplos.', 'info', 6000);
    }
}

(async () => {
    await carregar();
    checarVazio();
})();

})();
