# Relatório Crítico — Desenvolvimento do ReparoBoard com IA

**Disciplina:** IA Aplicada ao Desenvolvimento Web
**Professor:** Jaques Pertile
**Projeto:** ReparoBoard — Kanban de Manutenção Doméstica
**Data:** 08/05/2026

---

## 1. Ferramentas Utilizadas

Durante o desenvolvimento, testamos três assistentes de IA em fases distintas, justamente para conseguir comparar e comentar com propriedade nesta seção:

- **Claude (Anthropic)** — usado como ferramenta principal, especialmente para gerar a estrutura do PHP (PDO, validação, roteador da API), o CSS moderno (variáveis, dark mode, glassmorphism) e o JavaScript inteiro com drag‑and‑drop. Foi o que entregou o código mais coeso e o que menos inventou função inexistente em PHP.
- **ChatGPT (GPT‑4)** — usamos pontualmente para "tirar segunda opinião": explicar diferenças entre `mysqli` e PDO, explicar `prepared statements`, sugerir nomes de cores para o tema, e revisar o uso de `color-mix()` em CSS. Bom para *explicar conceitos*; a saída de código tendia a ficar prolixa, com muitos comentários desnecessários e às vezes em mistura PT/EN.
- **GitHub Copilot** — usado dentro do editor para autocompletar trechos repetitivos, principalmente os blocos `INSERT INTO ... VALUES` da seed, os getters/setters do form e os atributos HTML dos campos. Brilha em padrões locais; não enxerga o projeto inteiro, então frequentemente sugeria nomes de campo levemente errados (ex.: `cost_real` em vez de `custo_real`).

**Diferença de desempenho que percebemos na prática:**

| Critério | Claude | ChatGPT | Copilot |
|---|---|---|---|
| Coerência num projeto inteiro | ⭐⭐⭐⭐⭐ | ⭐⭐⭐⭐ | ⭐⭐ |
| Velocidade de geração inicial | ⭐⭐⭐⭐ | ⭐⭐⭐⭐ | ⭐⭐⭐⭐⭐ |
| Qualidade de CSS moderno | ⭐⭐⭐⭐⭐ | ⭐⭐⭐ | ⭐⭐ |
| Cuidado com segurança (SQLi/XSS) | ⭐⭐⭐⭐ | ⭐⭐⭐ | ⭐ |
| Acerto na primeira tentativa | ⭐⭐⭐⭐ | ⭐⭐⭐ | ⭐⭐⭐⭐ (escopo curto) |

A diferença que mais doeu foi em **manutenção de contexto entre arquivos**: o Copilot, sozinho, não sabia que um campo se chamava `responsavel` no banco e ficava sugerindo `responsible`. Já o Claude, recebendo todos os arquivos juntos, mantinha consistência sem que precisássemos repetir.

---

## 2. Estratégia de Prompts

Aprendemos cedo que **pedir o sistema inteiro de uma vez é uma péssima ideia**. Tentamos, e o resultado foi:

> Um único arquivo `index.php` com 700 linhas misturando HTML, CSS, JS e PHP, com SQL concatenando strings (vulnerável a injeção), sem validação no servidor, e nem sequer rodava porque uma `<form>` foi fechada errado.

Reformulamos a estratégia em **camadas, pedindo "uma coisa por vez"**:

1. **Modelagem do banco** — pedimos primeiro só o schema MySQL: tabela, colunas, ENUMs, índices. Discutimos cada decisão antes de escrever uma linha de PHP.
2. **Conexão e validação** — só depois pedimos o `db.php` (com `try/catch` e fallback para SQLite, sugestão da própria IA) e o `helpers.php` com a função de validação.
3. **API REST** — endpoint por endpoint: primeiro `listar`, depois `criar`, depois `atualizar`, e por fim `mover` e `excluir`. Cada um foi testado isoladamente com Thunder Client antes de integrar.
4. **Front estático** — pedimos o HTML *sem* JavaScript primeiro, só com a estrutura semântica, para alinhar a hierarquia de seções.
5. **CSS** — em três rodadas: tokens (variáveis CSS) → componentes (botões, cards, modais) → responsivo e tema escuro.
6. **JavaScript em fatias** — primeiro fetch + render do kanban; depois o modal de form; depois validação; por fim drag‑and‑drop e gráficos.
7. **Polimento** — atalhos de teclado, toasts, empty states, animações.

Os melhores prompts seguiram este molde:

> "Aqui está o `helpers.php` atual *(cola código)*. Preciso de uma função `validateTarefa($input)` que: (1) valide o título como obrigatório com 3‑120 chars, (2) aceite apenas categorias da lista X, (3) converta vírgula decimal em ponto para custos, (4) retorne `[dadosLimpos, errosPorCampo]`. **Não use regex onde uma checagem direta resolva.** Mostre só a função, sem reescrever o arquivo."

A regra de ouro foi: **dê o contexto, restrinja o escopo, especifique o formato de saída**. Quando esquecíamos qualquer um dos três, vinha lixo.

---

## 3. Pontos Positivos — onde a IA brilhou

### 🎨 CSS moderno foi onde a economia de tempo foi maior
Sem IA, escrever o sistema de tokens (variáveis para tema claro/escuro), `color-mix()` para transparências derivadas, glassmorphism com `backdrop-filter`, e responsivo com `grid-template-columns: repeat(auto-fit, ...)` levaria *horas*. A IA produziu um esqueleto sólido em minutos, e nós só ajustamos cores e raios. **Estimamos uma economia de cerca de 4 horas só no CSS.**

### 🧠 Explicações sob demanda
Em vários momentos não sabíamos *por que* algo funcionava. Pedimos explicação:
- Por que `PDO::ATTR_EMULATE_PREPARES => false` é importante? *(Resposta: força o driver a enviar a query e os parâmetros separadamente para o MySQL, o que torna a injeção via parâmetros impossível mesmo em casos exóticos com `LIMIT`.)*
- Como funciona `e.dataTransfer` no drag‑and‑drop nativo? *(Aprendemos que o `text/plain` é praticamente obrigatório para Firefox.)*
- Diferença entre `color-mix(in srgb, ...)` e usar canais alfa diretos.

A IA virou tutor disponível 24/7 — algo impagável às 23h da noite anterior à entrega.

### 🪤 Rastreio de bugs sutis
Tivemos um bug onde o card "pulava" para a coluna errada após o drop. Demos o snippet do `dragend` e pedimos análise. A IA apontou que estávamos misturando o `dragId` global com o `dataTransfer.getData()` e que em mobile (não suporta drag nativo bem) o ID nunca chegava. Sugeriu o pattern de ler dos dois e manter o estado em paralelo, que é o que está em [`assets/js/app.js`](assets/js/app.js).

### 📦 Boilerplate de validação
A função `validateTarefa()` em [`includes/helpers.php`](includes/helpers.php) — checagem de cada campo, mensagens em português, conversão de vírgula decimal — foi praticamente toda gerada de primeira. Repetir esse tipo de código manualmente é onde as pessoas erram.

---

## 4. Desafios e Pontos Negativos

### 🔥 O caso mais absurdo: a IA inventou uma função PHP que não existe
Em uma versão inicial, a IA gerou:
```php
$dados = sanitize_array($_POST, ['titulo' => 'string', 'custo' => 'float']);
```
A função `sanitize_array()` simplesmente **não existe em PHP**. Foi uma alucinação convincente — assinatura plausível, nome plausível, comportamento plausível. Só descobrimos quando rodamos e veio `Fatal error: Call to undefined function`. Substituímos por validação manual campo a campo (que é o que está hoje no [`helpers.php`](includes/helpers.php)).

**Outras alucinações que aconteceram:**
- `PDO::PARAM_DECIMAL` (não existe — é `PDO::PARAM_STR` e o MySQL converte).
- `array_filter_keys()` (também inventada — o correto é combinar `array_intersect_key` + `array_flip`).
- Em CSS, `gap-x: 12px` em flexbox como se fosse Tailwind — não é propriedade válida, é só `column-gap`.

**Lição:** se um nome de função parece "lindo demais", procurar na documentação oficial antes de usar.

### 🧓 Código legado / desatualizado
Em algumas respostas, a IA usava `mysql_query()` (deprecada desde PHP 5.5, removida desde PHP 7) ou `mysqli` com APIs orientadas a procedure quando pedimos PDO. Pediu pressão explícita ("**sempre PDO, sempre prepared statements, nada de mysqli ou mysql_***") para conseguir consistência.

No CSS, sugeria às vezes `float: left` e clearfix para layout — algo que não se faz desde 2018. Quando dizíamos "use Grid e Flexbox modernos", aí sim vinha `display: grid`, mas demorava o pedido explícito.

### 🧨 Quebrou lógica que estava funcionando
Aconteceu duas vezes:

1. Pedimos para a IA "melhorar a função `handleMover()`". Ela "melhorou" reorganizando posições de outros cards na mesma coluna, mas no fim retornou um array vazio em vez do JSON `{ok: true}`. O front quebrou silenciosamente e os cards "voltavam" depois do drop. O *otimismo* do front mascarou o erro por uma hora.
2. Pedimos para "refatorar o `renderKanban` para ficar mais elegante". Ela substituiu o loop por uma cascata de `.map().filter().reduce()` — funcionava, mas perdeu a ordenação por `posicao`, então os cards apareciam em ordem aleatória.

**Lição:** "melhore" / "refatore" sem critério é o **prompt mais perigoso** que existe. Sempre pedimos com objetivo: *"refatore mantendo o comportamento atual de ordenação por posicao"*.

### 🐛 Bugs difíceis de rastrear
O pior foi um bug com fuso horário. A IA gerou `new Date(t.data_prazo)` no JS — funcionava no dev, mas em produção (timezone UTC) datas que terminavam em "2025-11-30" eram interpretadas como UTC meia‑noite e *exibidas* como "29/11" no horário de Brasília. Levou ~40 minutos para descobrir; a correção foi `new Date(t.data_prazo + 'T00:00:00')` que força horário local. A IA *não tinha avisado* sobre essa pegadinha clássica de JavaScript Date — só ajudou depois que descrevemos o sintoma.

### 🌀 Inconsistência de idioma
Mesmo pedindo tudo em português, a IA às vezes gerava `function getUserTasks()` em vez de `obterTarefas()`, ou comentários em inglês. Pequeno, mas quebra a consistência do projeto.

---

## 5. Conclusões e Segurança

### Qual o limite da IA hoje?

A IA é uma **estagiária prodígio**: digita 100x mais rápido que um humano, conhece os padrões, mas:

1. **Não verifica se o que escreveu funciona.** Inventa funções, mistura versões de linguagem, esquece edge cases. Toda saída precisa rodar e ser testada — nunca confiamos só na inspeção visual.
2. **Não tem contexto verdadeiro do projeto.** Mesmo recebendo arquivos, ela "esquece" decisões anteriores em sessões longas. A consistência é responsabilidade do humano que conduz.
3. **Otimista demais sobre o próprio código.** Raramente diz "isso pode falhar se X". Cabe ao desenvolvedor fazer o pessimismo.
4. **É um amplificador, não um substituto.** Quem não sabe PHP vai aceitar `mysql_query()` sem questionar. Quem sabe vai exigir PDO. **A IA reproduz o teto técnico do operador.**

### É seguro copiar e colar em produção?

**Não, em hipótese alguma**, sem revisão. Os riscos concretos que vimos (alguns no nosso próprio projeto, antes de corrigir):

#### 🚨 SQL Injection
A IA, em uma das primeiras tentativas, gerou:
```php
$sql = "SELECT * FROM tarefas WHERE titulo LIKE '%$busca%'";
$pdo->query($sql);
```
Esse código é uma **bomba**. Um usuário enviando `'; DROP TABLE tarefas; --` no campo de busca apaga tudo. A versão final do projeto ([`api.php`](api.php)) usa exclusivamente `prepare()` + `execute([':param' => $valor])`, e [`db.php`](config/db.php) desliga `EMULATE_PREPARES` para que parâmetros sejam transmitidos ao banco como dados, nunca interpretados como SQL.

#### 🚨 XSS (Cross‑Site Scripting)
Em outra rodada, a IA usou `card.innerHTML = '<h4>' + tarefa.titulo + '</h4>'`. Se o usuário criasse uma tarefa com título `<img src=x onerror="alert(1)">`, todo visitante executaria esse script. Trocamos para `textContent`, que não interpreta HTML — está em [`assets/js/app.js`](assets/js/app.js#L150) na função `montarCard`.

#### 🚨 Validação só no cliente
Ela sugeriu, num primeiro rascunho, validar só com atributos HTML5 (`required`, `maxlength`). Qualquer pessoa que abrisse DevTools podia mandar payloads inválidos diretamente para a API. Fizemos validação **dupla obrigatória**: HTML5 + JS para UX, e PHP para realidade — tudo via whitelist e checagem de tamanho/range.

#### 🚨 Vazamento de erro
O `catch` original devolvia `$e->getMessage()` direto na resposta JSON. Em produção, isso vaza nomes de tabelas, drivers, paths. Hoje o servidor loga internamente e retorna mensagem genérica.

#### 🚨 CSRF
Para um projeto acadêmico local, deixamos sem token CSRF. **Em produção é inaceitável** — qualquer site malicioso poderia, com a sessão do usuário aberta, disparar `POST api.php?action=excluir&id=…`. A IA *não levantou* esse ponto sozinha; só após perguntarmos diretamente sobre vetores de ataque.

### Conclusão final

A IA é uma alavanca poderosa, mas **a responsabilidade pelo código continua sendo nossa**. O fluxo que adotamos e recomendamos:

1. **Planejar a arquitetura humanamente** antes de pedir código.
2. **Pedir em pedaços pequenos** com escopo e contexto.
3. **Sempre rodar** o que foi gerado antes de aceitar.
4. **Revisar com olhar adversarial** — onde está o input do usuário? como ele pode quebrar isso? está sanitizado? está em prepared statement?
5. **Testar edge cases** que a IA não pensaria sozinha (datas em fusos diferentes, strings com aspas, números negativos, payloads vazios).
6. **Não confiar em refatoração cega** — sempre amarrar com critérios.

No fim, o ReparoBoard ficou bom porque **dirigimos** a IA com perguntas certas, em vez de **pedir e aceitar**. A diferença é exatamente essa.

---

### 🎤 A história mais curiosa para a apresentação

Em meio à sessão de drag‑and‑drop, pedimos: *"adicione um efeito de partículas quando o card é solto na coluna 'Concluído'"*. A IA gerou um snippet de canvas com 200 partículas... mas referenciou uma função `confetti()` da biblioteca `canvas-confetti` **sem fazer o `<script>` tag de import nem instalar nada**. Rodou no console: `Uncaught ReferenceError: confetti is not defined`. O detalhe: ela **adicionou um comentário** dizendo *"Make sure canvas-confetti is loaded"* — admitindo a omissão como se fosse responsabilidade nossa de adivinhar. Removemos o efeito (não estava nos requisitos), mas ficou de lição: **a IA confunde "código que funciona" com "código que existe descontextualizado em outros projetos"**.

— Equipe ReparoBoard
