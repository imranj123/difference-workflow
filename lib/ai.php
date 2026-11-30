<?php
declare(strict_types=1);
// AI request reader: paste a client's message (text and/or screenshots), Claude turns it into jobs,
// and they go straight to the account lead for brief approval. The account lead still checks every brief.

// Works with ChatGPT (OpenAI API key) or Claude (Anthropic API key). If both keys are set, 'ai_provider' picks one.
function ai_provider(): string {
    $p = (string)cfg('ai_provider', '');
    if ($p === 'openai' && (string)cfg('openai_api_key', '') !== '') return 'openai';
    if ($p === 'anthropic' && (string)cfg('anthropic_api_key', '') !== '') return 'anthropic';
    if ((string)cfg('openai_api_key', '') !== '') return 'openai';
    if ((string)cfg('anthropic_api_key', '') !== '') return 'anthropic';
    return '';
}
function ai_configured(): bool { return ai_provider() !== ''; }
function ai_name(): string { return ai_provider() === 'anthropic' ? 'Claude' : 'ChatGPT'; }
function ai_model(): string { return ai_provider() === 'anthropic' ? (string)cfg('ai_model', 'claude-sonnet-5-5') : (string)cfg('openai_model', 'gpt-6.2-sol'); }

// Ask Claude to read the message. Returns ['jobs' => [...], 'question' => string|null].
function ai_read_request(string $text, array $images, int $brandHint = 0): array {
    if (!ai_configured()) throw new RuntimeException('AI is not set up yet. Add the API key to config.php (see Settings › App connectors).');
    $text = trim($text);
    if ($text === '' && !$images) throw new RuntimeException('Paste the client\'s message or a screenshot of it first.');

    $brands = rows('SELECT id, name FROM brands WHERE active = 1 ORDER BY name');
    $brandIds = array_map(fn($b) => (int)$b['id'], $brands);
    $brandList = implode("\n", array_map(fn($b) => '- id ' . $b['id'] . ': ' . $b['name'] . ((int)$b['id'] === internal_brand_id() ? ' (the agency itself, internal work)' : ''), $brands));
    $designP = implode(', ', array_keys(PLATFORMS['design']));
    $reelP = implode(', ', array_keys(PLATFORMS['reel']));
    $hintName = $brandHint ? (string)val('SELECT name FROM brands WHERE id = ?', [$brandHint]) : '';
    $today = date('l j F Y');

    $system = "You work for " . cfg('agency', 'a digital marketing agency') . " in Sri Lanka. A manager pastes a message from a client (copied from WhatsApp, email or a screenshot). "
        . "Turn it into design jobs for the team. Today is $today (Sri Lanka time).\n\n"
        . "Brands (clients) you can choose from:\n$brandList\n\n"
        . ($hintName ? "The manager says this message is from: $hintName (id $brandHint).\n\n" : '')
        . "Rules:\n"
        . "- One job per separate piece of work the client asks for (e.g. '3 posts for the sale' is 3 jobs). Don't merge different pieces; don't split one piece.\n"
        . "- job_type: 'design' for static posts, carousels, stories, flyers and print; 'reel' for videos and reels; 'blog' for written articles.\n"
        . "- format: 'static', 'carousel' (several slides; give slide_count if stated) or 'print' (flyers, banners, brochures, anything printed; put size/paper/quantity in print_specs). For reels: 'story' if the video is for stories or status, otherwise leave it empty.\n"
        . "- platforms: choose only from this list. Design: $designP. Reels: $reelP. If the client doesn't say, leave it empty.\n"
        . "- title: short and specific, like 'Christmas offer post' or 'Poya day greeting'. Not a sentence.\n"
        . "- brief: what the client asked for, in clear plain English for the designer: the key message, offer details, prices, dates, text that must appear, colours or references they mentioned. Keep the client's exact wording for any text to put on the design. Don't invent anything the client didn't say.\n"
        . "- caption: only if the client gave caption text or clearly asked for specific caption wording.\n"
        . "- due_date: YYYY-MM-DD only if the client gave a deadline or a posting date (work out words like 'tomorrow' or 'Friday' from today's date). For a posting date, set due_date one day before it. Otherwise null.\n"
        . "- urgent: true only if the client says it's urgent, ASAP, or needed today.\n"
        . "- If the message is in Sinhala, Tamil or mixed language, still write everything in English.\n"
        . "- If you can't tell which brand it is, or the message doesn't ask for any work, return no jobs and ask one short question instead.\n"
        . "Always answer in the create_jobs format.";

    $jobSchema = [
        'type' => 'object',
        'properties' => [
            'brand_id' => ['type' => 'integer', 'enum' => $brandIds, 'description' => 'Which brand this is for'],
            'title' => ['type' => 'string'],
            'brief' => ['type' => 'string'],
            'caption' => ['type' => 'string'],
            'job_type' => ['type' => 'string', 'enum' => ['design', 'reel', 'blog']],
            'format' => ['type' => 'string', 'enum' => ['static', 'carousel', 'print', 'story']],
            'slide_count' => ['type' => 'integer'],
            'print_specs' => ['type' => 'string'],
            'platforms' => ['type' => 'array', 'items' => ['type' => 'string']],
            'due_date' => ['type' => ['string', 'null']],
            'urgent' => ['type' => 'boolean'],
            'urgent_note' => ['type' => 'string'],
        ],
        'required' => ['brand_id', 'title', 'brief', 'job_type'],
    ];
    $tool = ['name' => 'create_jobs', 'description' => 'Create the jobs for the team, or ask the manager one question if the message is unclear.',
        'input_schema' => ['type' => 'object', 'properties' => [
            'jobs' => ['type' => 'array', 'items' => $jobSchema],
            'question' => ['type' => 'string', 'description' => 'Only when no jobs can be made: one short question for the manager'],
        ], 'required' => ['jobs']]];

    $content = [];
    foreach (array_slice($images, 0, 5) as $img) $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $img['mime'], 'data' => base64_encode($img['data'])]];
    $content[] = ['type' => 'text', 'text' => $text !== '' ? "Client message:\n\"\"\"\n" . mb_substr($text, 0, 12000) . "\n\"\"\"" : 'The client\'s message is in the screenshot(s) above.'];

    if (ai_provider() === 'openai') return ai_openai_call($system, $text, $images, $brandIds);

    $r = http_call('POST', rtrim((string)cfg('anthropic_base', 'https://api.anthropic.com'), '/') . '/v1/messages', [
        'x-api-key: ' . cfg('anthropic_api_key'), 'anthropic-version: 2023-06-01', 'content-type: application/json',
    ], json_encode(['model' => ai_model(), 'max_tokens' => 4000, 'system' => $system, 'tools' => [$tool],
        'tool_choice' => ['type' => 'tool', 'name' => 'create_jobs'], 'messages' => [['role' => 'user', 'content' => $content]]], JSON_UNESCAPED_UNICODE), false, 90);

    if ($r['code'] !== 200) {
        $m = (string)($r['json']['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
        throw new RuntimeException(match ($r['code']) {
            401 => 'The Anthropic API key is wrong or was removed. Check config.php.',
            400 => str_contains($m, 'credit') ? 'The Anthropic account is out of credit. Add credit at console.anthropic.com.' : 'Claude could not read this: ' . $m,
            429 => 'Too many requests to Claude right now. Wait a minute and try again.',
            529, 503 => 'Claude is busy right now. Try again in a minute.',
            0 => 'Could not reach Claude: ' . $m,
            default => 'Claude: ' . $m,
        });
    }
    foreach ((array)($r['json']['content'] ?? []) as $c) if (($c['type'] ?? '') === 'tool_use' && ($c['name'] ?? '') === 'create_jobs') {
        $in = (array)($c['input'] ?? []);
        return ['jobs' => array_values(array_filter((array)($in['jobs'] ?? []), 'is_array')), 'question' => trim((string)($in['question'] ?? '')) ?: null];
    }
    throw new RuntimeException('Claude did not give an answer. Try again.');
}

// ChatGPT: the Responses API with a strict JSON schema, so the answer always fits the job fields.
function ai_openai_call(string $system, string $text, array $images, array $brandIds): array {
    $nullable = fn(string $t) => ['type' => [$t, 'null']];
    $job = ['type' => 'object', 'additionalProperties' => false, 'properties' => [
        'brand_id' => ['type' => 'integer', 'enum' => $brandIds], 'title' => ['type' => 'string'], 'brief' => ['type' => 'string'],
        'caption' => $nullable('string'), 'job_type' => ['type' => 'string', 'enum' => ['design', 'reel', 'blog']],
        'format' => ['type' => ['string', 'null'], 'enum' => ['static', 'carousel', 'print', 'story', null]], 'slide_count' => $nullable('integer'),
        'print_specs' => $nullable('string'), 'platforms' => ['type' => 'array', 'items' => ['type' => 'string']],
        'due_date' => $nullable('string'), 'urgent' => ['type' => 'boolean'], 'urgent_note' => $nullable('string'),
    ]];
    $job['required'] = array_keys($job['properties']);
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['jobs', 'question'], 'properties' => [
        'jobs' => ['type' => 'array', 'items' => $job],
        'question' => ['type' => ['string', 'null'], 'description' => 'Only when no jobs can be made: one short question for the manager'],
    ]];
    $parts = [['type' => 'input_text', 'text' => $text !== '' ? "Client message:\n\"\"\"\n" . mb_substr($text, 0, 12000) . "\n\"\"\"" : 'The client\'s message is in the screenshot(s).']];
    foreach (array_slice($images, 0, 5) as $img) $parts[] = ['type' => 'input_image', 'image_url' => 'data:' . $img['mime'] . ';base64,' . base64_encode($img['data'])];
    $r = http_call('POST', rtrim((string)cfg('openai_base', 'https://api.openai.com'), '/') . '/v1/responses', [
        'Authorization: Bearer ' . cfg('openai_api_key'), 'Content-Type: application/json',
    ], json_encode(['model' => ai_model(), 'instructions' => $system, 'input' => [['role' => 'user', 'content' => $parts]],
        'text' => ['format' => ['type' => 'json_schema', 'name' => 'create_jobs', 'strict' => true, 'schema' => $schema]],
        'max_output_tokens' => 8000], JSON_UNESCAPED_UNICODE), false, 120);
    if ($r['code'] !== 200) {
        $m = (string)($r['json']['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
        $code = (string)($r['json']['error']['code'] ?? '');
        throw new RuntimeException(match (true) {
            $r['code'] === 401 => 'The OpenAI API key is wrong or was removed. Check config.php.',
            $code === 'insufficient_quota' || str_contains($m, 'quota') => 'The OpenAI account is out of credit. Add credit at platform.openai.com › Billing.',
            $code === 'model_not_found' || str_contains($m, 'model') && $r['code'] === 404 => 'That ChatGPT model isn\'t available on your account (' . ai_model() . '). Set a different one in config.php: \'openai_model\' => \'…\'.',
            $r['code'] === 429 => 'Too many requests to ChatGPT right now. Wait a minute and try again.',
            $r['code'] >= 500 => 'ChatGPT is busy right now. Try again in a minute.',
            $r['code'] === 0 => 'Could not reach ChatGPT: ' . $m,
            default => 'ChatGPT: ' . $m,
        });
    }
    $out = '';
    foreach ((array)($r['json']['output'] ?? []) as $item) foreach ((array)($item['content'] ?? []) as $c) {
        if (($c['type'] ?? '') === 'refusal') throw new RuntimeException('ChatGPT would not read this message.');
        if (($c['type'] ?? '') === 'output_text') $out .= (string)$c['text'];
    }
    $in = json_decode($out, true);
    if (!is_array($in)) throw new RuntimeException('ChatGPT did not give an answer. Try again.');
    return ['jobs' => array_values(array_filter((array)($in['jobs'] ?? []), 'is_array')), 'question' => trim((string)($in['question'] ?? '')) ?: null];
}

// Create the jobs the AI found and send each one for brief approval.
function ai_make_jobs(array $u, array $jobs, string $original): array {
    $made = [];
    $known = array_merge(array_keys(PLATFORMS['design']), array_keys(PLATFORMS['reel']));
    foreach (array_slice($jobs, 0, 15) as $j) {
        $brandId = (int)($j['brand_id'] ?? 0);
        $brand = $brandId ? brand_get($brandId) : null;
        if (!$brand || !$brand['active']) continue;
        $type = in_array($j['job_type'] ?? '', ['reel', 'blog'], true) ? $j['job_type'] : 'design';
        $fmt = $j['format'] ?? 'static';
        $isPrint = $type === 'design' && $fmt === 'print';
        $plats = array_values(array_intersect(array_map('strval', (array)($j['platforms'] ?? [])), $known));
        $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($j['due_date'] ?? '')) && strtotime((string)$j['due_date']) >= strtotime('today') ? (string)$j['due_date'] : '';
        $internal = $brandId === internal_brand_id();
        $d = [
            'brand_id' => $brandId, 'title' => mb_substr(trim((string)($j['title'] ?? '')) ?: 'New request', 0, 200),
            'brief' => trim((string)($j['brief'] ?? '')), 'caption' => trim((string)($j['caption'] ?? '')),
            'platform' => $type === 'blog' ? 'Website blog' : ($isPrint ? 'Print' : implode(', ', $plats)),
            'due_date' => $due, 'designer_id' => 0, 'job_type' => $type,
            'design_format' => $fmt === 'carousel' ? 'carousel' : 'static', 'reel_format' => $fmt === 'story' ? 'story' : 'reel', 'slide_count' => (int)($j['slide_count'] ?? 0),
            'is_print' => $isPrint, 'print_specs' => $isPrint ? mb_substr(trim((string)($j['print_specs'] ?? '')), 0, 255) : '',
            'internal' => $internal, 'send' => true, 'source_message_id' => null,
            'urgent' => !empty($j['urgent']), 'urgent_note' => !empty($j['urgent']) ? mb_substr(trim((string)($j['urgent_note'] ?? '')), 0, 255) : '',
        ];
        $id = create_task($u, $d);
        log_event($id, $u, 'created it with AI from a client message', 'log');
        if (trim($original) !== '') log_event($id, $u, "Client's message:\n" . mb_substr(trim($original), 0, 3000), 'note');
        $made[] = ['id' => $id, 'title' => $d['title'], 'brand' => $brand['name'], 'type' => $isPrint ? 'Print' : ($type === 'reel' ? 'Reel' : ($type === 'blog' ? 'Blog' : ($fmt === 'carousel' ? 'Carousel' : 'Post'))),
            'due' => $due ? date('j M', strtotime($due)) : null, 'urgent' => $d['urgent'], 'platforms' => $d['platform'], 'brief' => mb_strimwidth($d['brief'], 0, 220, '…'), 'url' => url('task', ['id' => $id])];
    }
    return $made;
}
