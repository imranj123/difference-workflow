<?php
declare(strict_types=1);
// Content plan reader: upload a plan made outside the app (PDF, Word, Excel, CSV, images or pasted text)
// and ChatGPT (or Claude) turns it into calendar items: posts, carousels, reels, stories and blogs.
// Nothing is sent to the client: the manager checks the calendar first.

const PLAN_MAX_BYTES = 20000000;

// Read an uploaded file into something the AI can take: a PDF or image as-is, other documents as text.
function plan_file_part(string $tmp, string $name, string $mime): array {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $size = (int)@filesize($tmp);
    if ($size <= 0) throw new RuntimeException("$name is empty.");
    if ($size > PLAN_MAX_BYTES) throw new RuntimeException("$name is too big (the limit is 20 MB). Save a smaller PDF or paste the text.");
    if ($ext === 'pdf') return ['kind' => 'pdf', 'name' => $name, 'data' => (string)file_get_contents($tmp)];
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return ['kind' => 'image', 'name' => $name, 'mime' => $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg'), 'data' => (string)file_get_contents($tmp)];
    if (in_array($ext, ['txt', 'csv', 'tsv', 'md'], true)) return ['kind' => 'text', 'name' => $name, 'text' => mb_substr((string)file_get_contents($tmp), 0, 60000)];
    if ($ext === 'docx') return ['kind' => 'text', 'name' => $name, 'text' => plan_docx_text($tmp)];
    if ($ext === 'xlsx') return ['kind' => 'text', 'name' => $name, 'text' => plan_xlsx_text($tmp)];
    throw new RuntimeException("$name: use a PDF, Word (.docx), Excel (.xlsx), CSV or an image. For Google Docs or Sheets, download it as PDF or Excel first.");
}
function plan_docx_text(string $path): string {
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new RuntimeException('That Word file could not be opened.');
    $xml = (string)$z->getFromName('word/document.xml'); $z->close();
    $xml = preg_replace(['#</w:p>#', '#<w:tab/>#', '#</w:tc>#', '#</w:tr>#'], ["\n", "\t", "\t", "\n"], $xml);
    return mb_substr(trim(html_entity_decode(strip_tags((string)$xml), ENT_QUOTES | ENT_XML1, 'UTF-8')), 0, 60000);
}
// Every sheet as tab-separated rows, so tables keep their columns.
function plan_xlsx_text(string $path): string {
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new RuntimeException('That Excel file could not be opened.');
    $shared = [];
    if (($ss = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = @simplexml_load_string($ss);
        if ($sx) foreach ($sx->si as $si) { $t = ''; if (isset($si->t)) $t = (string)$si->t; foreach ($si->r as $r) $t .= (string)$r->t; $shared[] = $t; }
    }
    $out = '';
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = $z->getNameIndex($i);
        if (!preg_match('#^xl/worksheets/sheet\d+\.xml$#', (string)$n)) continue;
        $sx = @simplexml_load_string((string)$z->getFromName($n));
        if (!$sx || !isset($sx->sheetData)) continue;
        $out .= "--- " . basename((string)$n, '.xml') . " ---\n";
        foreach ($sx->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $v = (string)($cell->v ?? '');
                $type = (string)$cell['t'];
                if ($type === 's') $v = $shared[(int)$v] ?? '';
                elseif ($type === 'inlineStr') $v = (string)($cell->is->t ?? '');
                elseif ($v !== '' && is_numeric($v) && (float)$v > 40000 && (float)$v < 60000 && preg_match('/^\d+(\.0+)?$/', $v)) $v .= ' (Excel date ' . date('Y-m-d', (int)(((float)$v - 25569) * 86400)) . ')';
                $cells[] = str_replace(["\t", "\n"], ' ', $v);
            }
            if (implode('', $cells) !== '') $out .= implode("\t", $cells) . "\n";
            if (strlen($out) > 60000) break 2;
        }
    }
    $z->close();
    if (trim($out) === '') throw new RuntimeException('That Excel file looks empty.');
    return $out;
}

// Ask the AI for calendar items. Returns ['items' => [...], 'note' => string|null].
function ai_read_plan(array $c, string $text, array $parts): array {
    if (!ai_configured()) throw new RuntimeException('AI is not set up yet. Add the API key to config.php (see Settings › App connectors).');
    if (trim($text) === '' && !$parts) throw new RuntimeException('Upload the content plan or paste it first.');
    $month = cal_label($c);
    $postP = implode(', ', array_keys(PLATFORMS['design']));
    $reelP = implode(', ', array_keys(PLATFORMS['reel']));
    $system = "You work for " . cfg('agency', 'a digital marketing agency') . " in Sri Lanka. A manager uploads a social media content plan for the brand \"{$c['brand_name']}\" that was made outside our app "
        . "(a PDF, Word or Excel file, screenshots or pasted text). Turn it into items for our content calendar for $month.\n\n"
        . "Rules:\n"
        . "- One item per planned post, carousel, reel, story or blog. Keep the plan's order and dates. Don't invent posts that aren't in the plan, and don't merge separate posts.\n"
        . "- kind: 'post' (single image), 'carousel' (several slides), 'reel' (video), 'story' (stories / status) or 'blog' (website article).\n"
        . "- date: YYYY-MM-DD. The calendar is for $month; if the plan gives only a day or weekday, pick the date inside $month. If a post has no date at all, use null (it becomes an idea).\n"
        . "- title: a short name (e.g. 'Poya greeting', 'Product launch teaser'). concept: the idea, visual direction and key message, copied faithfully from the plan.\n"
        . "- slides: for carousels, the copy for each slide in order (otherwise an empty list).\n"
        . "- caption: the caption if the plan has one, else null. Keep hashtags. Keep the plan's language (Sinhala, Tamil or English).\n"
        . "- platforms: for posts and carousels pick from: $postP. For reels pick from: $reelP. Use what the plan says; if it says nothing use Instagram feed and Facebook post (posts) or Instagram reel and Facebook reel (reels). Stories and blogs: empty list.\n"
        . "- note: one short line for the manager about anything you were unsure of or skipped, else null.";
    $nullable = fn(string $t) => ['type' => [$t, 'null']];
    $item = ['type' => 'object', 'additionalProperties' => false, 'properties' => [
        'date' => $nullable('string'), 'kind' => ['type' => 'string', 'enum' => array_keys(CAL_KINDS)], 'title' => ['type' => 'string'],
        'concept' => ['type' => 'string'], 'slides' => ['type' => 'array', 'items' => ['type' => 'string']], 'caption' => $nullable('string'),
        'platforms' => ['type' => 'array', 'items' => ['type' => 'string']],
    ]];
    $item['required'] = array_keys($item['properties']);
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['items', 'note'], 'properties' => [
        'items' => ['type' => 'array', 'items' => $item], 'note' => $nullable('string'),
    ]];
    $intro = 'The content plan' . ($parts ? ' is in the attached file' . (count($parts) > 1 ? 's' : '') : '') . (trim($text) !== '' ? ($parts ? ', plus these notes' : '') . ":\n\"\"\"\n" . mb_substr(trim($text), 0, 30000) . "\n\"\"\"" : '.');
    $docs = array_values(array_filter($parts, fn($p) => $p['kind'] === 'text'));
    foreach ($docs as $d) $intro .= "\n\nFile \"" . $d['name'] . "\":\n\"\"\"\n" . $d['text'] . "\n\"\"\"";

    if (ai_provider() === 'openai') {
        $content = [];
        foreach ($parts as $p) {
            if ($p['kind'] === 'pdf') $content[] = ['type' => 'input_file', 'filename' => $p['name'], 'file_data' => 'data:application/pdf;base64,' . base64_encode($p['data'])];
            elseif ($p['kind'] === 'image') $content[] = ['type' => 'input_image', 'image_url' => 'data:' . $p['mime'] . ';base64,' . base64_encode($p['data'])];
        }
        $content[] = ['type' => 'input_text', 'text' => $intro];
        $r = http_call('POST', rtrim((string)cfg('openai_base', 'https://api.openai.com'), '/') . '/v1/responses', [
            'Authorization: Bearer ' . cfg('openai_api_key'), 'Content-Type: application/json',
        ], json_encode(['model' => ai_model(), 'instructions' => $system, 'input' => [['role' => 'user', 'content' => $content]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'calendar_items', 'strict' => true, 'schema' => $schema]],
            'max_output_tokens' => 16000], JSON_UNESCAPED_UNICODE), false, 170);
        if ($r['code'] !== 200) throw new RuntimeException(ai_error_text($r, 'ChatGPT'));
        $out = '';
        foreach ((array)($r['json']['output'] ?? []) as $o) foreach ((array)($o['content'] ?? []) as $cc) {
            if (($cc['type'] ?? '') === 'refusal') throw new RuntimeException('ChatGPT would not read this file.');
            if (($cc['type'] ?? '') === 'output_text') $out .= (string)$cc['text'];
        }
        $in = json_decode($out, true);
        if (!is_array($in)) throw new RuntimeException(($r['json']['status'] ?? '') === 'incomplete' ? 'The plan is too long to read in one go. Split it into two files and import them one after the other.' : 'ChatGPT did not give an answer. Try again.');
    } else {
        $content = [];
        foreach ($parts as $p) {
            if ($p['kind'] === 'pdf') $content[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($p['data'])]];
            elseif ($p['kind'] === 'image') $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $p['mime'], 'data' => base64_encode($p['data'])]];
        }
        $content[] = ['type' => 'text', 'text' => $intro];
        $r = http_call('POST', rtrim((string)cfg('anthropic_base', 'https://api.anthropic.com'), '/') . '/v1/messages', [
            'x-api-key: ' . cfg('anthropic_api_key'), 'anthropic-version: 2023-06-01', 'content-type: application/json',
        ], json_encode(['model' => ai_model(), 'max_tokens' => 16000, 'system' => $system,
            'tools' => [['name' => 'calendar_items', 'description' => 'Save the calendar items', 'input_schema' => $schema]],
            'tool_choice' => ['type' => 'tool', 'name' => 'calendar_items'], 'messages' => [['role' => 'user', 'content' => $content]]], JSON_UNESCAPED_UNICODE), false, 170);
        if ($r['code'] !== 200) throw new RuntimeException(ai_error_text($r, 'Claude'));
        $in = null;
        foreach ((array)($r['json']['content'] ?? []) as $cc) if (($cc['type'] ?? '') === 'tool_use') $in = (array)($cc['input'] ?? []);
        if (!is_array($in)) throw new RuntimeException('Claude did not give an answer. Try again.');
    }
    return ['items' => array_values(array_filter((array)($in['items'] ?? []), 'is_array')), 'note' => trim((string)($in['note'] ?? '')) ?: null];
}
function ai_error_text(array $r, string $who): string {
    $m = (string)($r['json']['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
    $code = (string)($r['json']['error']['code'] ?? '');
    return match (true) {
        $r['code'] === 401 => "The $who API key is wrong or was removed. Check config.php.",
        $code === 'insufficient_quota' || str_contains($m, 'quota') || str_contains($m, 'credit') => "The $who account is out of credit.",
        $r['code'] === 429 => "Too many requests to $who right now. Wait a minute and try again.",
        $r['code'] === 413 || str_contains($m, 'too large') => 'The file is too big for ' . $who . '. Save a smaller PDF, or split the plan.',
        $r['code'] >= 500 => "$who is busy right now. Try again in a minute.",
        $r['code'] === 0 => "Could not reach $who (it may have taken too long): $m",
        default => "$who: $m",
    };
}

// Put the items on the calendar. Dates in another month become ideas, with the planned date kept in the idea.
function plan_save_items(array $c, array $u, array $items): array {
    $added = 0; $ideas = 0; $sort = (int)val('SELECT COALESCE(MAX(sort), 0) FROM calendar_items WHERE calendar_id = ?', [$c['id']]);
    $known = array_merge(array_keys(PLATFORMS['design']), array_keys(PLATFORMS['reel']));
    foreach ($items as $it) {
        $kind = array_key_exists((string)($it['kind'] ?? ''), CAL_KINDS) ? (string)$it['kind'] : 'post';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($it['date'] ?? '')) && strtotime((string)$it['date']) ? (string)$it['date'] : null;
        $concept = trim((string)($it['concept'] ?? ''));
        $rg = cal_range($c);
        if ($date && ($date < $rg['start'] || $date > $rg['end'])) { $concept = 'Planned for ' . date('j M Y', strtotime($date)) . ".\n" . $concept; $date = null; }
        if (!$date) $ideas++; else $added++;
        $slides = $kind === 'carousel' ? array_values(array_filter(array_map(fn($s) => trim((string)$s), (array)($it['slides'] ?? [])), 'strlen')) : [];
        $plats = in_array($kind, ['story', 'blog'], true) ? [] : array_values(array_unique(array_filter(array_map(fn($p) => trim((string)$p), (array)($it['platforms'] ?? [])), fn($p) => $p !== '')));
        $plats = array_map(function ($p) use ($known) { foreach ($known as $k) if (strcasecmp($k, $p) === 0) return $k; return mb_substr($p, 0, 40); }, $plats);
        q('INSERT INTO calendar_items (item_date, kind, title, concept, slides, links, caption, platforms, calendar_id, created_by, sort) VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)', [
            $date, $kind, mb_substr(trim((string)($it['title'] ?? '')), 0, 200), $concept !== '' ? $concept : null,
            $slides ? json_encode($slides, JSON_UNESCAPED_UNICODE) : null, trim((string)($it['caption'] ?? '')) ?: null,
            $plats ? mb_substr(implode(', ', $plats), 0, 500) : null, $c['id'], $u['id'], ++$sort,
        ]);
    }
    return [$added, $ideas];
}

// Handle the import form: files in $_FILES['plan'], notes in 'plan_text'. Returns the message to show.
function plan_import(array $c, array $u): string {
    $parts = [];
    $f = $_FILES['plan'] ?? null;
    if ($f && is_array($f['name'])) {
        foreach ($f['name'] as $i => $n) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            if ($f['error'][$i] !== UPLOAD_ERR_OK) throw new RuntimeException("$n did not upload. If it's large, save a smaller PDF.");
            $parts[] = plan_file_part($f['tmp_name'][$i], (string)$n, (string)$f['type'][$i]);
        }
    }
    if (count($parts) > 5) throw new RuntimeException('Upload up to 5 files at a time.');
    @set_time_limit(240);
    session_pause();
    $r = ai_read_plan($c, (string)post('plan_text'), $parts);
    if (!$r['items']) throw new RuntimeException(ai_name() . ' did not find any posts in that plan.' . ($r['note'] ? ' ' . $r['note'] : ''));
    [$added, $ideas] = plan_save_items($c, $u, $r['items']);
    log_event_cal($c, $u, "imported a content plan with " . ai_name() . " ($added on dates" . ($ideas ? ", $ideas as ideas" : '') . ')');
    return ai_name() . " added $added item" . ($added === 1 ? '' : 's') . ' to the calendar' . ($ideas ? " and $ideas idea" . ($ideas === 1 ? '' : 's') . ' without a date' : '') . '. Check them before you send the link to the client.' . ($r['note'] ? ' Note: ' . $r['note'] : '');
}
function log_event_cal(array $c, array $u, string $text): void { error_log('[calendar ' . $c['id'] . '] ' . $u['name'] . ' ' . $text); }
