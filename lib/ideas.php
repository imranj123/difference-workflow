<?php
declare(strict_types=1);
// Ideation: an internal mood board for a client brief. Invited people pin notes, links and pictures;
// the lead shortlists, ChatGPT writes the shortlist up as concepts, and that becomes a PDF for the client.

const IDEA_COLORS = ['yellow' => '#FEF3C7', 'pink' => '#FCE7F3', 'blue' => '#DBEAFE', 'green' => '#DCFCE7', 'purple' => '#EDE9FE', 'white' => '#FFFFFF'];

function ideas_migrate(): void {
    db()->exec("CREATE TABLE IF NOT EXISTS idea_boards (
        id INT AUTO_INCREMENT PRIMARY KEY, brand_id INT NULL, title VARCHAR(200) NOT NULL, brief TEXT NULL, due_date DATE NULL,
        created_by INT NOT NULL, status ENUM('open','closed') NOT NULL DEFAULT 'open', write_up MEDIUMTEXT NULL, write_up_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS idea_people (board_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (board_id, user_id)) ENGINE=InnoDB");
    db()->exec("CREATE TABLE IF NOT EXISTS ideas (
        id INT AUTO_INCREMENT PRIMARY KEY, board_id INT NOT NULL, user_id INT NOT NULL, kind ENUM('note','link','image') NOT NULL,
        title VARCHAR(200) NULL, body TEXT NULL, url VARCHAR(1000) NULL, file VARCHAR(120) NULL, color VARCHAR(12) NOT NULL DEFAULT 'yellow',
        x INT NOT NULL DEFAULT 40, y INT NOT NULL DEFAULT 40, shortlisted TINYINT(1) NOT NULL DEFAULT 0, sort INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (board_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS idea_likes (idea_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (idea_id, user_id)) ENGINE=InnoDB");
}

function idea_board(int $id): ?array {
    return row('SELECT ib.*, b.name brand_name, b.color brand_color, u.name creator_name FROM idea_boards ib LEFT JOIN brands b ON b.id = ib.brand_id LEFT JOIN users u ON u.id = ib.created_by WHERE ib.id = ?', [$id]);
}
// Who runs the board: the account lead and whoever made it. They shortlist and write it up.
function idea_lead(array $b, array $u): bool { return $u['role'] === 'admin' || (int)$b['created_by'] === (int)$u['id']; }
function idea_can_see(array $b, array $u): bool {
    if (idea_lead($b, $u)) return true;
    return (bool)val('SELECT 1 FROM idea_people WHERE board_id = ? AND user_id = ?', [$b['id'], $u['id']]);
}
function idea_boards_for(array $u): array {
    return rows("SELECT ib.*, b.name brand_name, b.color brand_color, (SELECT COUNT(*) FROM ideas i WHERE i.board_id = ib.id) n_ideas,
        (SELECT COUNT(*) FROM ideas i WHERE i.board_id = ib.id AND i.user_id = ?) my_ideas
        FROM idea_boards ib LEFT JOIN brands b ON b.id = ib.brand_id
        WHERE ? = 'admin' OR ib.created_by = ? OR EXISTS (SELECT 1 FROM idea_people p WHERE p.board_id = ib.id AND p.user_id = ?)
        ORDER BY ib.status = 'closed', ib.created_at DESC", [$u['id'], $u['role'], $u['id'], $u['id']]);
}
// Open boards waiting on this person's ideas (for the menu count and Your week).
function ideas_wanted(array $u): array {
    try {
        return rows("SELECT ib.id, ib.title, ib.due_date FROM idea_boards ib JOIN idea_people p ON p.board_id = ib.id AND p.user_id = ?
            WHERE ib.status = 'open' AND NOT EXISTS (SELECT 1 FROM ideas i WHERE i.board_id = ib.id AND i.user_id = ?) ORDER BY ib.due_date IS NULL, ib.due_date", [$u['id'], $u['id']]);
    } catch (Throwable $e) { return []; }
}
function idea_dir(int $boardId): string {
    $d = APP_ROOT . '/storage/ideas/' . $boardId;
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}
function idea_img_url(array $i): string { return rtrim((string)cfg('app_url'), '/') . '/idea_img.php?id=' . (int)$i['id']; }
function idea_youtube_id(string $url): ?string {
    return preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([\w-]{11})~', $url, $m) ? $m[1] : null;
}
function idea_json(array $i, array $u, array $b): array {
    $host = $i['url'] ? (string)parse_url((string)$i['url'], PHP_URL_HOST) : '';
    $yt = $i['url'] ? idea_youtube_id((string)$i['url']) : null;
    return [
        'id' => (int)$i['id'], 'kind' => $i['kind'], 'title' => (string)$i['title'], 'body' => (string)$i['body'],
        'url' => (string)$i['url'], 'host' => preg_replace('/^www\./', '', $host), 'thumb' => $i['file'] ? idea_img_url($i) : ($yt ? "https://img.youtube.com/vi/$yt/hqdefault.jpg" : ''),
        'color' => IDEA_COLORS[$i['color']] ?? IDEA_COLORS['yellow'], 'colorKey' => $i['color'], 'x' => (int)$i['x'], 'y' => (int)$i['y'],
        'short' => (bool)$i['shortlisted'], 'likes' => (int)$i['likes'], 'liked' => (bool)$i['liked'],
        'by' => (string)$i['author'], 'mine' => (int)$i['user_id'] === (int)$u['id'], 'canEdit' => (int)$i['user_id'] === (int)$u['id'] || idea_lead($b, $u),
        'at' => ago($i['created_at']),
    ];
}
function idea_items(array $b, array $u, bool $shortOnly = false): array {
    return rows('SELECT i.*, us.name author, (SELECT COUNT(*) FROM idea_likes l WHERE l.idea_id = i.id) likes,
        (SELECT COUNT(*) FROM idea_likes l WHERE l.idea_id = i.id AND l.user_id = ?) liked
        FROM ideas i JOIN users us ON us.id = i.user_id WHERE i.board_id = ?' . ($shortOnly ? ' AND i.shortlisted = 1' : '') . ' ORDER BY ' . ($shortOnly ? 'i.sort, i.id' : 'i.id'), [$u['id'], $b['id']]);
}

// ---- ChatGPT write-up of the shortlist ----
function idea_write_up(array $b, array $u): array {
    if (!ai_configured()) throw new RuntimeException('AI is not set up yet. Add the ChatGPT key to config.php (Settings › App connectors).');
    $short = idea_items($b, $u, true);
    if (!$short) throw new RuntimeException('Shortlist at least one idea first (the star on each card).');
    $lines = []; $pics = [];
    foreach ($short as $n => $i) {
        $lines[] = '#' . ($n + 1) . ' [id ' . $i['id'] . ', ' . $i['kind'] . ', by ' . $i['author'] . ']'
            . ($i['title'] ? ' ' . $i['title'] . '.' : '') . ($i['body'] ? ' ' . $i['body'] : '') . ($i['url'] ? ' Link: ' . $i['url'] : '') . ($i['file'] ? ' (picture attached)' : '');
        if ($i['file'] && count($pics) < 8) { $p = idea_dir((int)$b['id']) . '/' . basename((string)$i['file']); if (is_file($p)) $pics[] = ['id' => (int)$i['id'], 'data' => base64_encode((string)file_get_contents($p))]; }
    }
    $system = "You are a creative strategist at " . cfg('agency', 'a digital marketing agency') . " in Sri Lanka. The team ran an internal ideation for a client brief and shortlisted the ideas below. "
        . "Turn them into a short, polished set of creative concepts to present to the client. Merge ideas that belong together; keep the team's thinking, don't invent facts, prices or promises. "
        . "Plain, confident English a client can read in a minute per concept. Each concept lists which idea ids it came from (use them so the deck can show their pictures). "
        . "EVERY shortlisted idea must appear in at least one concept's idea_ids: the team starred them on purpose, so don't drop any. If an idea doesn't fit a concept, fold it into the closest one as an execution point. "
        . "Also write the campaign around the concepts: a campaign name, the objective, the audience, the key message, the tone, the platforms, the phases (use the timing in the brief, e.g. Month 1, 2, 3; otherwise a sensible launch, build and close), "
        . "the deliverables (posts, reels, stories, print, events — with rough quantities only when the brief or ideas give them), how success will be measured, and next steps for the client. Keep each item short and specific to this brief. "
        . "Then go into detail with a content plan: 8 to 15 ready-to-brief pieces (reels, posts, carousels, stories) that bring the concepts to life across the phases. "
        . "For each piece give the format, a working title, the phase, the hook (first 3 seconds or headline), what we see (for reels, the shots in order; for posts and carousels, the visual and the text on each slide), the voice-over or on-screen text, a ready caption, and the reference links from the ideas or brief that inspired it (copy the exact URLs given, never invent links). "
        . "Every link the team added should appear on at least one piece or concept.";
    $concept = ['type' => 'object', 'additionalProperties' => false, 'properties' => [
        'title' => ['type' => 'string'], 'big_idea' => ['type' => 'string'], 'description' => ['type' => 'string'],
        'execution' => ['type' => 'array', 'items' => ['type' => 'string']], 'sample_caption' => ['type' => ['string', 'null']],
        'why_it_works' => ['type' => 'string'], 'idea_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
        'reference_links' => ['type' => 'array', 'items' => ['type' => 'string']],
    ]];
    $piece = ['type' => 'object', 'additionalProperties' => false, 'properties' => [
        'format' => ['type' => 'string', 'enum' => ['Reel', 'Post', 'Carousel', 'Story', 'Video', 'Other']], 'title' => ['type' => 'string'], 'phase' => ['type' => 'string'],
        'concept' => ['type' => 'string'], 'hook' => ['type' => 'string'], 'visuals' => ['type' => 'array', 'items' => ['type' => 'string']],
        'script' => ['type' => 'string'], 'caption' => ['type' => 'string'], 'reference_links' => ['type' => 'array', 'items' => ['type' => 'string']],
        'idea_ids' => ['type' => 'array', 'items' => ['type' => 'integer']]]];
    $piece['required'] = array_keys($piece['properties']);
    $concept['required'] = array_keys($concept['properties']);
    $strs = ['type' => 'array', 'items' => ['type' => 'string']];
    $phase = ['type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'timing', 'focus', 'activities'], 'properties' => [
        'name' => ['type' => 'string'], 'timing' => ['type' => 'string'], 'focus' => ['type' => 'string'], 'activities' => $strs]];
    $campaign = ['type' => 'object', 'additionalProperties' => false, 'properties' => [
        'name' => ['type' => 'string'], 'objective' => ['type' => 'string'], 'audience' => ['type' => 'string'], 'key_message' => ['type' => 'string'], 'tone' => ['type' => 'string'],
        'platforms' => $strs, 'phases' => ['type' => 'array', 'items' => $phase], 'deliverables' => $strs, 'kpis' => $strs, 'next_steps' => $strs]];
    $campaign['required'] = array_keys($campaign['properties']);
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['deck_title', 'intro', 'campaign', 'concepts', 'content'], 'properties' => [
        'deck_title' => ['type' => 'string'], 'intro' => ['type' => 'string'], 'campaign' => $campaign, 'concepts' => ['type' => 'array', 'items' => $concept],
        'content' => ['type' => 'array', 'items' => $piece],
    ]];
    $bl = brief_refs($b)['links'];
    $userText = "Client: " . ($b['brand_name'] ?: 'not set') . "\nProject: {$b['title']}\nBrief:\n\"\"\"\n" . trim((string)$b['brief']) . "\n\"\"\"\n" . ($bl ? "Reference links in the brief:\n- " . implode("\n- ", $bl) . "\n" : '') . "\nShortlisted ideas:\n" . implode("\n", $lines);
    if (ai_provider() === 'openai') {
        $content = [['type' => 'input_text', 'text' => $userText]];
        foreach ($pics as $p) { $content[] = ['type' => 'input_text', 'text' => 'Picture for idea id ' . $p['id'] . ':']; $content[] = ['type' => 'input_image', 'image_url' => 'data:image/jpeg;base64,' . $p['data']]; }
        $r = http_call('POST', rtrim((string)cfg('openai_base', 'https://api.openai.com'), '/') . '/v1/responses', ['Authorization: Bearer ' . cfg('openai_api_key'), 'Content-Type: application/json'],
            json_encode(['model' => ai_model(), 'instructions' => $system, 'input' => [['role' => 'user', 'content' => $content]],
                'text' => ['format' => ['type' => 'json_schema', 'name' => 'concepts', 'strict' => true, 'schema' => $schema]], 'max_output_tokens' => 24000], JSON_UNESCAPED_UNICODE), false, 170);
        if ($r['code'] !== 200) throw new RuntimeException(ai_error_text($r, 'ChatGPT'));
        $out = '';
        foreach ((array)($r['json']['output'] ?? []) as $o) foreach ((array)($o['content'] ?? []) as $cc) if (($cc['type'] ?? '') === 'output_text') $out .= (string)$cc['text'];
        $res = json_decode($out, true);
    } else {
        $content = [['type' => 'text', 'text' => $userText]];
        foreach ($pics as $p) { $content[] = ['type' => 'text', 'text' => 'Picture for idea id ' . $p['id'] . ':']; $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => $p['data']]]; }
        $r = http_call('POST', rtrim((string)cfg('anthropic_base', 'https://api.anthropic.com'), '/') . '/v1/messages', ['x-api-key: ' . cfg('anthropic_api_key'), 'anthropic-version: 2023-06-01', 'content-type: application/json'],
            json_encode(['model' => ai_model(), 'max_tokens' => 24000, 'system' => $system, 'tools' => [['name' => 'concepts', 'description' => 'Save the concepts', 'input_schema' => $schema]],
                'tool_choice' => ['type' => 'tool', 'name' => 'concepts'], 'messages' => [['role' => 'user', 'content' => $content]]], JSON_UNESCAPED_UNICODE), false, 170);
        if ($r['code'] !== 200) throw new RuntimeException(ai_error_text($r, 'Claude'));
        $res = null;
        foreach ((array)($r['json']['content'] ?? []) as $cc) if (($cc['type'] ?? '') === 'tool_use') $res = (array)($cc['input'] ?? []);
    }
    if (!is_array($res) || empty($res['concepts'])) throw new RuntimeException(ai_name() . ' did not give an answer. Try again.');
    $known = $bl; foreach ($short as $i) if ($i['url']) $known[] = (string)$i['url'];
    $keep = fn($ls) => array_values(array_filter((array)$ls, fn($x) => in_array($x, $known, true)));
    $res['content'] = (array)($res['content'] ?? []);
    foreach ($res['concepts'] as &$c) $c['reference_links'] = $keep($c['reference_links'] ?? []); unset($c);
    foreach ($res['content'] as &$c) $c['reference_links'] = $keep($c['reference_links'] ?? []); unset($c);
    $res['show_ideas'] = 1; // the deck ends with every starred idea in full
    $used = []; foreach ($res['concepts'] as $c) foreach ((array)($c['idea_ids'] ?? []) as $x) $used[(int)$x] = 1;
    $res['missed'] = array_values(array_filter(array_map(fn($i) => (int)$i['id'], $short), fn($id) => empty($used[$id])));
    q('UPDATE idea_boards SET write_up = ?, write_up_at = NOW() WHERE id = ?', [json_encode($res, JSON_UNESCAPED_UNICODE), $b['id']]);
    return $res;
}

// "+ New client" in a brand picker: makes the brand (Settings › Brands & approvals) on the spot, with sensible defaults.
function quick_brand(array $u): int {
    if (post('brand_id') !== '__new') return (int)post('brand_id');
    if (!in_array($u['role'], ['admin', 'manager'], true)) throw new RuntimeException('Only managers can add a new client.');
    $name = mb_substr(trim(post('new_brand')), 0, 120);
    if ($name === '') throw new RuntimeException('Type the new client\'s name.');
    if ($id = (int)val('SELECT id FROM brands WHERE LOWER(name) = LOWER(?) LIMIT 1', [$name])) { q('UPDATE brands SET active = 1 WHERE id = ?', [$id]); return $id; }
    $palette = ['#2F6B45', '#2563EB', '#DB2777', '#D97706', '#7C3AED', '#0891B2', '#DC2626', '#65A30D'];
    q("INSERT INTO brands (name, color, approval_rule, cycle_day) VALUES (?, ?, 'any', 1)", [$name, $palette[crc32($name) % count($palette)]]);
    $id = (int)db()->lastInsertId();
    if ($u['role'] !== 'admin') alert_role('admin', $u['name'] . ' added a new client: ' . $name . '. Add the logo, approvers and settings in Settings › Brands. ' . url('settings', ['tab' => 'brands']), null, (int)$u['id']);
    return $id;
}
function new_brand_option(): string { return '<option value="__new">+ Add a new client…</option>'; }
function new_brand_field(): string { return '<div class="field new-brand" hidden><label for="new_brand">New client\'s name</label><input id="new_brand" name="new_brand" maxlength="120" placeholder="e.g. Laguna Beach Resort"><p class="muted small">It\'s added to Settings › Brands &amp; approvals. Add the logo and approvers there later.</p></div>'; }

// Pictures and links attached to an ideation brief. Stored as JSON: {"links":[...],"pics":["brief_ab12.jpg",...]}
function brief_refs(array $b): array {
    $r = json_decode((string)($b['brief_refs'] ?? ''), true);
    return ['links' => array_values((array)($r['links'] ?? [])), 'pics' => array_values((array)($r['pics'] ?? []))];
}
function brief_links_from(string $text): array {
    $out = [];
    foreach (preg_split('/[\s,]+/', $text) as $l) {
        if ($l === '') continue;
        if (!preg_match('~^https?://~i', $l)) $l = 'https://' . $l;
        if (filter_var($l, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $l)) $out[] = mb_substr($l, 0, 1000);
    }
    return array_slice(array_values(array_unique($out)), 0, 20);
}
function brief_save_pics(int $boardId, array $files): array {
    $out = [];
    if (empty($files['name']) || !is_array($files['name'])) return $out;
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    foreach ($files['name'] as $k => $_) {
        if (count($out) >= 12) break;
        if (($files['error'][$k] ?? 1) !== UPLOAD_ERR_OK) continue;
        $tmp = $files['tmp_name'][$k];
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset($ext[$mime]) || !@getimagesize($tmp)) continue;
        $name = 'brief_' . bin2hex(random_bytes(6)) . '.' . $ext[$mime];
        if (move_uploaded_file($tmp, idea_dir($boardId) . '/' . $name)) $out[] = $name;
    }
    return $out;
}
function brief_pic_url(int $boardId, string $f): string { return rtrim((string)cfg('app_url'), '/') . '/idea_img.php?b=' . $boardId . '&f=' . rawurlencode($f); }
function brief_refs_html(array $b): string {
    $r = brief_refs($b);
    if (!$r['links'] && !$r['pics']) return '';
    $h = '<div class="brief-refs">';
    if ($r['pics']) { $h .= '<div class="brief-pics">'; foreach ($r['pics'] as $f) { $u = h(brief_pic_url((int)$b['id'], $f)); $h .= '<a href="' . $u . '" target="_blank" rel="noopener"><img src="' . $u . '" alt="Brief picture" loading="lazy"></a>'; } $h .= '</div>'; }
    if ($r['links']) { $h .= '<ul class="brief-links">'; foreach ($r['links'] as $l) $h .= '<li><a href="' . h($l) . '" target="_blank" rel="noopener noreferrer">' . h(preg_replace('~^https?://(www\.)?~', '', $l)) . '</a></li>'; $h .= '</ul>'; }
    return $h . '</div>';
}

// Editing the campaign part of a write-up: lists are one item per line; phases are one block each.
function idea_lines(string $v): array { return array_values(array_filter(array_map(fn($x) => trim(preg_replace('/^[-•*]\s*/u', '', $x)), preg_split('/\R/', $v)), 'strlen')); }
