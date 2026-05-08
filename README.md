# 🛠️ ReparoBoard — Kanban de Manutenção Doméstica

Trabalho da disciplina ministrada pelo **Prof. Jaques Pertile** — desenvolvido com auxílio de IA generativa (Claude / GitHub Copilot / ChatGPT) para escrita de código, layout, consultas SQL e resolução de bugs.

> Painel kanban completo para registrar reparos residenciais, com prioridades, custos, prazos, drag‑and‑drop, dashboard, gráficos, busca, filtros, dark mode, exportação JSON e validação dupla (cliente + servidor).

---

## ✅ Requisitos atendidos

| Requisito | Onde está implementado |
|-----------|------------------------|
| Back‑end PHP | `api.php`, `config/db.php`, `includes/helpers.php` |
| HTML / CSS  | `index.php`, `assets/css/style.css` |
| JavaScript (Vanilla) | `assets/js/app.js` |
| Persistência (BD) | MySQL (XAMPP) — fallback automático para SQLite |
| **C**reate | `POST api.php?action=criar` |
| **R**ead   | `GET  api.php?action=listar` + `?action=stats` |
| **U**pdate | `POST api.php?action=atualizar&id=…` + `?action=mover&id=…` |
| **D**elete | `POST api.php?action=excluir&id=…` |
| Validação cliente | `assets/js/app.js` → `validarFormCliente()` (real‑time, HTML5 + JS) |
| Validação servidor | `includes/helpers.php` → `validateTarefa()` (whitelist de enums, comprimentos, ranges) |
| Layout responsivo | media queries em `style.css` (1180px, 760px) |
| Interatividade | drag‑and‑drop, modais, toasts, atalhos de teclado, dark/light mode |

---

## 🚀 Como rodar (XAMPP)

1. **Pré-requisito:** [XAMPP](https://www.apachefriends.org/) instalado.
2. Esta pasta já está em `c:\xampp\htdocs\Trabalho Jaques Pertile\` ✅
3. Abra o **XAMPP Control Panel** e clique em **Start** em **Apache**. (MySQL é opcional — sem ele a aplicação cai automaticamente para SQLite gravando em `data/reparoboard.sqlite`.)
4. Acesse no navegador:
   ```
   http://localhost/Trabalho%20Jaques%20Pertile/
   ```
5. O banco e a tabela são criados automaticamente na primeira requisição.
6. Clique em **📦 Carregar demo** para popular com 10 tarefas de exemplo.

### Trocar de SQLite para MySQL (ou vice‑versa)
Edite [config/db.php](config/db.php) — as constantes `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` no topo. O fallback para SQLite é automático se a conexão MySQL falhar.

---

## ⌨️ Atalhos de teclado

| Tecla | Ação |
|-------|------|
| `N` | Nova tarefa |
| `/` | Focar na busca |
| `T` | Alternar tema claro/escuro |
| `Esc` | Fechar modal |
| `Enter` (em card) | Editar |
| `Delete` (em card) | Excluir |
| Duplo clique no card | Editar |

---

## 🧱 Estrutura de pastas

```
Trabalho Jaques Pertile/
├── index.php                # Página principal (HTML)
├── api.php                  # Endpoints JSON (CRUD + stats + seed + export)
├── config/
│   └── db.php               # Conexão PDO (MySQL → fallback SQLite) + schema
├── includes/
│   └── helpers.php          # Validação server-side, sanitização, JSON helpers
├── assets/
│   ├── css/style.css        # Estilo, temas, responsivo
│   └── js/app.js            # Lógica do front (CRUD, drag&drop, charts...)
├── sql/schema.sql           # Schema MySQL (referência)
├── data/                    # Criado automaticamente p/ SQLite (se cair no fallback)
├── README.md                # Este arquivo
└── RELATORIO.md             # Relatório crítico (Parte 2 do trabalho)
```

---

## 🧪 Testando rapidamente

1. **Criar** — botão "Nova tarefa" → preencha → Salvar.
2. **Editar** — clique em ✏️ ou duplo‑clique no card.
3. **Mover (Update)** — arraste o card entre colunas (drag‑and‑drop).
4. **Excluir** — botão 🗑️ no card → confirmação.
5. **Filtrar** — use a busca, categoria, prioridade ou checkbox "atrasadas".
6. **Exportar** — botão "⬇️ Exportar" baixa um JSON com tudo.
7. **Tentativas inválidas** — envie um título com 1 caractere ou custo negativo: vai bloquear no cliente; force via DevTools (`fetch`) e verá o servidor recusando com 422.

---

## 🔒 Segurança

- **SQL Injection:** todas as queries usam **PDO + prepared statements** com placeholders nomeados — nunca concatenamos input do usuário em SQL.
- **XSS:** o front usa `textContent` (não `innerHTML`) ao renderizar dados vindos do banco; o PHP usa `htmlspecialchars()` na renderização inicial.
- **Whitelist** para enums (categoria, prioridade, status) — recusa qualquer valor fora do conjunto válido.
- **Validação dupla** (cliente + servidor): o cliente é UX; o servidor é a fronteira real.
- **Erros** retornam mensagens amigáveis no JSON (`{ ok: false, erro, detalhes }`) sem vazar stack traces ao cliente.

Mais sobre os limites e armadilhas no [`RELATORIO.md`](RELATORIO.md).

---

## 👨‍💻 Stack

- PHP 8+ (PDO MySQL/SQLite)
- HTML5 semântico
- CSS moderno (Grid, Flex, custom properties, glassmorphism, `color-mix`)
- JavaScript Vanilla (ES2020) — sem frameworks, sem dependências externas
- MySQL 8 / MariaDB (XAMPP) — ou SQLite como fallback

Zero `npm install`, zero CDN bloqueando offline.
