<?php
/**
 * Funções utilitárias: validação, sanitização e respostas JSON.
 * Toda escrita no banco passa por validate() — nada confiável vem do cliente.
 */

declare(strict_types=1);

const CATEGORIAS_VALIDAS = [
    'eletrica', 'hidraulica', 'pintura', 'jardinagem',
    'moveis', 'eletrodomesticos', 'estrutural', 'limpeza', 'outros',
];
const PRIORIDADES_VALIDAS = ['baixa', 'media', 'alta', 'urgente'];
const STATUS_VALIDOS      = ['a_fazer', 'em_andamento', 'aguardando', 'concluido'];

function jsonResponse($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(string $msg, int $status = 400, array $details = []): void
{
    jsonResponse(['ok' => false, 'erro' => $msg, 'detalhes' => $details], $status);
}

function readJsonBody(): array
{
    $raw  = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        jsonError('Corpo da requisição inválido (JSON malformado).', 400);
    }
    return $data;
}

/**
 * Valida e normaliza o payload de uma tarefa.
 * Retorna [valoresLimpos, errosPorCampo].
 */
function validateTarefa(array $in, bool $isUpdate = false): array
{
    $erros = [];
    $out   = [];

    $titulo = trim((string)($in['titulo'] ?? ''));
    if ($titulo === '') {
        $erros['titulo'] = 'Título é obrigatório.';
    } elseif (mb_strlen($titulo) < 3) {
        $erros['titulo'] = 'Título deve ter pelo menos 3 caracteres.';
    } elseif (mb_strlen($titulo) > 120) {
        $erros['titulo'] = 'Título não pode passar de 120 caracteres.';
    } else {
        $out['titulo'] = $titulo;
    }

    $descricao = trim((string)($in['descricao'] ?? ''));
    if (mb_strlen($descricao) > 2000) {
        $erros['descricao'] = 'Descrição muito longa (máx. 2000).';
    } else {
        $out['descricao'] = $descricao !== '' ? $descricao : null;
    }

    $categoria = strtolower(trim((string)($in['categoria'] ?? 'outros')));
    if (!in_array($categoria, CATEGORIAS_VALIDAS, true)) {
        $erros['categoria'] = 'Categoria inválida.';
    } else {
        $out['categoria'] = $categoria;
    }

    $prioridade = strtolower(trim((string)($in['prioridade'] ?? 'media')));
    if (!in_array($prioridade, PRIORIDADES_VALIDAS, true)) {
        $erros['prioridade'] = 'Prioridade inválida.';
    } else {
        $out['prioridade'] = $prioridade;
    }

    $status = strtolower(trim((string)($in['status'] ?? 'a_fazer')));
    if (!in_array($status, STATUS_VALIDOS, true)) {
        $erros['status'] = 'Status inválido.';
    } else {
        $out['status'] = $status;
    }

    $local = trim((string)($in['local'] ?? ''));
    if (mb_strlen($local) > 80) {
        $erros['local'] = 'Local muito longo (máx. 80).';
    } else {
        $out['local'] = $local !== '' ? $local : null;
    }

    $responsavel = trim((string)($in['responsavel'] ?? ''));
    if (mb_strlen($responsavel) > 80) {
        $erros['responsavel'] = 'Responsável muito longo (máx. 80).';
    } else {
        $out['responsavel'] = $responsavel !== '' ? $responsavel : null;
    }

    foreach (['custo_estimado', 'custo_real'] as $campo) {
        $valor = $in[$campo] ?? 0;
        if (is_string($valor)) {
            $valor = str_replace([' ', 'R$'], '', $valor);
            $valor = str_replace(',', '.', $valor);
        }
        if (!is_numeric($valor)) {
            $erros[$campo] = 'Custo deve ser um número.';
            continue;
        }
        $valor = (float)$valor;
        if ($valor < 0) {
            $erros[$campo] = 'Custo não pode ser negativo.';
        } elseif ($valor > 9999999.99) {
            $erros[$campo] = 'Custo excede o limite.';
        } else {
            $out[$campo] = round($valor, 2);
        }
    }

    $prazo = trim((string)($in['data_prazo'] ?? ''));
    if ($prazo === '') {
        $out['data_prazo'] = null;
    } else {
        $d = DateTime::createFromFormat('Y-m-d', $prazo);
        if (!$d || $d->format('Y-m-d') !== $prazo) {
            $erros['data_prazo'] = 'Data de prazo inválida (use AAAA-MM-DD).';
        } else {
            $out['data_prazo'] = $prazo;
        }
    }

    if (($out['status'] ?? null) === 'concluido') {
        $out['data_conclusao'] = date('Y-m-d H:i:s');
    } else {
        $out['data_conclusao'] = null;
    }

    return [$out, $erros];
}

function safeId($v): ?int
{
    if (!is_numeric($v)) return null;
    $n = (int)$v;
    return $n > 0 ? $n : null;
}
