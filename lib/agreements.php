<?php
declare(strict_types=1);

// Client onboarding: the social media agreement. The parts in {braces} change per client; everything else is the fixed template.
// We sign first, the client signs through a link, then the signed PDF is emailed to both sides.

function agency_info(): array {
    return [
        'legal' => setting('agency_legal', 'The Difference Digital Private Limited'),
        'short' => setting('agency_short', 'The Difference Digital (Pvt) Ltd'),
        'regno' => setting('agency_regno', 'PV00224652'),
        'address' => setting('agency_address', '64, Barnes place, Colombo 7, Sri Lanka'),
        'footer_name' => setting('agency_footer_name', 'THE DIFFERENCE DIGITAL PVT LTD'),
        'email' => setting('agency_email', 'imran@thedifferencedigital.com'),
        'phone' => setting('agency_phone', '+94 77 241 6957'),
        'footer_address' => setting('agency_footer_address', '64, Barnes Place, Colombo 7.'),
        'signer' => setting('agency_signer', 'Imran Jiffry'),
        'signer_title' => setting('agency_signer_title', 'Chief Executive Officer'),
        'sig' => setting('agency_signature'),
    ];
}
const AGREEMENT_DEFAULT_SCOPE = "Platforms - Instagram, Facebook, Tiktok\n  16 Content a month (8 Posts | 8 Reels)\n  30 Stories\nContent Development\n  Monthly Content Plan\n  Design Posts\n  Story updates\n  Reels shoot\n  Conceptual photoshoot";

function agreement_get(int $id): ?array { return row('SELECT * FROM agreements WHERE id = ?', [$id]); }
function agreement_link(string $token): string {
    $base = rtrim((string)cfg('app_url'), '/');
    return cfg('pretty_links', true) ? "$base/s/$token" : "$base/agreement_sign.php?t=$token";
}
function agreement_dir(): string { $d = APP_ROOT . '/storage/agreements'; if (!is_dir($d)) mkdir($d, 0775, true); return $d; }

function ordinal_day(int $d): string {
    $s = ($d % 100 >= 11 && $d % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th'][$d % 10]);
    return $d . $s;
}
function long_date(string $ymd): string { $t = strtotime($ymd); return ordinal_day((int)date('j', $t)) . ' of ' . date('F Y', $t); }
function platforms_sentence(string $p): string {
    $l = array_values(array_filter(array_map('trim', explode(',', $p)), 'strlen'));
    if (count($l) < 2) return $l[0] ?? '';
    $last = array_pop($l);
    return implode(', ', $l) . ' & ' . $last;
}
function money_text(array $a): string { return $a['currency'] . ' ' . number_format((float)$a['cost'], fmod((float)$a['cost'], 1.0) ? 2 : 0); }

// Scope text: one item per line; indented lines are sub-items.
function scope_items(string $scope): array {
    $out = [];
    foreach (preg_split('/\R/', $scope) as $line) {
        if (trim($line) === '') continue;
        $sub = (bool)preg_match('/^(\s{2,}|\t|-\s|•\s|o\s)/', $line) && $out;
        $text = trim(preg_replace('/^\s*([-•o*]\s+)?/u', '', $line));
        if ($sub) $out[count($out) - 1]['sub'][] = $text; else $out[] = ['text' => $text, 'sub' => []];
    }
    return $out;
}

// The whole document as blocks; the sign page (HTML) and the PDF both draw from this.
function agreement_blocks(array $a): array {
    $A = agency_info(); $B = $a['brand_name']; $S = $A['short'];
    $b = [];
    $b[] = ['title', 'SOCIAL MEDIA AGREEMENT'];
    $b[] = ['date', date('j.n.Y', strtotime($a['agreement_date']))];
    $b[] = ['h', 'PARTIES'];
    $b[] = ['party', '(1) ', [[$a['company_name'], true], [', incorporated and registered in ' . (trim((string)($a['country'] ?? '')) ?: 'Sri Lanka') . ' whose registered office is at ', false], [rtrim($a['address'], '. ') . '.', false]]];
    $b[] = ['party', '(2) ', [[$A['legal'], true], [', incorporated and registered in Sri Lanka with company number ', false], [$A['regno'], true], [' whose registered office is at ', false], [$A['address'] . '.', true]]];
    $b[] = ['h', '1. BACKGROUND'];
    $b[] = ['p', "$S has expertise in creating content. $S operates a service based on this system, which can be provided to $B."];
    $b[] = ['p', 'For the period of ' . long_date($a['start_date']) . ' until ' . long_date($a['end_date']) . ", social media content will be built for $B on " . platforms_sentence($a['platforms'])];
    $b[] = ['p', "To provide, via $S will be as below,"];
    $b[] = ['scope', scope_items($a['scope'])];
    $b[] = ['p', "$S has the right to bill additionally, upon mutual agreement, for any additional development, based on an approval from $B."];
    $b[] = ['h', '2. GENERAL CONDITIONS'];
    $b[] = ['p', "The Service supplied under this Agreement shall be subject to $S.’s general terms and conditions as set forth in (“Terms & Conditions”)."];
    $b[] = ['h', '3. REMUNERATION / INVOICING AND PAYMENT TERMS'];
    $b[] = ['p', 'The cost for service will be ' . money_text($a) . ' per month to be paid at ' . ordinal_day((int)$a['pay_day']) . ' of each month.'];
    $b[] = ['p', 'Invoice will be sent by ' . ordinal_day((int)$a['invoice_day']) . ' of each month.'];
    $b[] = ['h', '4. TERMS & CONDITIONS'];
    $tc = [
        ['4.1 Scope, Retainer & Revisions', [
            ['p', 'The agreed retainer is based on the defined scope and duration of services. Any increase in scope, deliverables, platforms, or duration shall require written agreement and may result in a revised retainer.'],
            ['p', 'Each deliverable includes up to three (3) rounds of revisions. Any revisions beyond this, or changes requested after final approval, shall be treated as additional work and billed separately.']]],
        ['4.2 Definitions', [
            ['p', 'For the purposes of this Agreement:'],
            ['p', "Service Pause means a temporary suspension of services initiated by the $B with the intention to resume at a later date."],
            ['p', 'Termination / Discontinuation means the permanent cessation of services. Both terms shall have the same meaning and legal effect.']]],
        ['4.3 Client Silence & Deemed Discontinuation', [
            ['p', "If the $B fails to respond after the completion of a billing cycle, including failure to respond to the upcoming month’s content plan, approvals, messages, or calls, and remains unresponsive for seven (7) consecutive calendar days, such silence shall be deemed a discontinuation of services."],
            ['p', 'In such cases:'],
            ['ul', ['The engagement shall be concluded, and', 'The Service Provider shall be entitled to charge a service closure fee equal to twenty percent (20%) of the monthly retainer.']]]],
        ['4.4 Client-Initiated Service Pause', [
            ['p', "If the $B requests a pause of services without providing a confirmed resumption date, the request shall be treated as a service pause."],
            ['p', 'In such instances:'],
            ['ul', ['A service holding fee of up to fifty percent (50%) of the monthly retainer may be charged to cover allocated resources and operational costs;', 'All services, timelines, and deliverables shall remain suspended; and', 'The Service Provider reserves the right to release or reassign resources during the pause period.']]]],
        ['4.5 Resumption After Service Pause', [
            ['p', 'If services are resumed within sixty (60) calendar days from the date of pause, the service holding fee shall be adjusted against the first invoice issued upon resumption.'],
            ['p', 'If services are not resumed within this period, the service holding fee shall be deemed non-refundable, and the engagement shall be considered concluded unless otherwise agreed in writing.']]],
        ['4.6 Continuation After Initial Term', [
            ['p', "The services provided by $S shall continue on a month-to-month basis following the conclusion of the initial three (3) month contract period, unless the $B provides written notice of termination in accordance with Clause 4.7. The same monthly retainer and agreed service terms shall continue to apply during the continuation period unless otherwise agreed in writing by both parties."]]],
        ['4.7 Planned Termination With Prior Notice', [
            ['p', 'Either party may terminate or discontinue the engagement by providing one (1) month prior written notice.'],
            ['p', "Services shall continue during the notice period, and the $B shall be invoiced for the final month of service in accordance with the agreed retainer."]]],
        ['4.8 Sudden Termination Without Prior Notice', [
            ['p', "If the $B discontinues services without providing the required notice, the $B shall be obligated to pay the full monthly retainer equivalent to the notice period, allowing the Service Provider to conclude the engagement without financial loss."]]],
        ['4.9 Suspension for Non-Response During Active Month', [
            ['p', "If the $B fails to provide required approvals, inputs, or information within ten (10) business days, despite two (2) follow-up reminders, the Service Provider may suspend services."],
            ['p', 'Upon suspension:'],
            ['ul', ['A suspension fee of twenty percent (20%) of the monthly retainer may be applied, and', 'All timelines shall automatically extend by the duration of the suspension.']]]],
        ['4.10 Performance Disclaimer', [
            ['p', 'The Service Provider does not guarantee specific outcomes including reach, engagement, sales, or follower growth. Payment obligations are based solely on services rendered and not on performance results.']]],
        ['4.11 Client Dependency Delays', [
            ['p', "Any delays caused by the {$B}’s failure to provide assets, briefs, approvals, access, or information shall not be deemed a breach of this Agreement and shall automatically extend project timelines."]]],
        ['4.12 Working Hours & Urgent Requests', [
            ['p', 'Services shall be rendered during standard business hours. Any urgent or out-of-scope requests may be accepted solely at the Service Provider’s discretion and may be billed separately or scheduled according to availability.']]],
        ['4.13 Intellectual Property, Usage Scope, Additional Work & Rush Requests', [
            ['p', 'All social media content created under this Agreement forms part of the agreed monthly scope and shall be invoiced under the monthly retainer for use strictly on the agreed social media platforms.'],
            ['p', 'Any adaptation, modification, repurposing, or reuse of the content beyond the agreed scope — including print media, non-social media video usage, resized or reformatted artworks, or any other derivative work — shall be treated as additional work and shall not be included under the monthly retainer.'],
            ['p', 'Such additional work shall:'],
            ['ul', ['Be quoted separately based on the requirement,', 'Be executed only upon written approval of the quotation, and', 'Be scheduled according to the Service Provider’s standard production timelines.']],
            ['p', 'Urgent or expedited requests are not guaranteed. Where such requests are accepted, they shall be subject to an additional rush fee, agreed upon in writing prior to commencement. In the absence of such agreement, work shall proceed under standard timelines.']]],
        ['4.14 Confidentiality & Data Security', [
            ['p', "The Service Provider shall maintain the confidentiality of all information shared by the $B and implement reasonable security measures to safeguard data and access credentials."]]],
        ['4.15 Force Majeure', [
            ['p', 'Neither party shall be held liable for delays or suspension caused by events beyond reasonable control, including natural disasters, government restrictions, or national emergencies. Any such suspension shall be documented in writing.']]],
    ];
    foreach ($tc as [$head, $parts]) { $b[] = ['sh', $head]; foreach ($parts as $p) $b[] = $p; }
    $b[] = ['h', '5. REPRESENTATION AND WARRANTIES –'];
    $b[] = ['p', "$S hereby represents, undertakes and warrants that the services provided by $S under this Agreement does not violate/infringe, or shall not at any time during or after this Agreement violate/infringe the intellectual property rights of any third party IN WITNESS WHEREOF the parties hereto have hereunto set their hands as on the date of this Agreement."];
    $b[] = ['h', '6. CONFIDENTIALITY AND DATA SECURITY'];
    $b[] = ['sh', '6.1 Confidential Information'];
    $b[] = ['p', "$S agrees to maintain the confidentiality of all information shared by $B during the course of this engagement, including but not limited to social media account credentials, internal strategies, marketing plans, and any other sensitive or proprietary business information."];
    $b[] = ['sh', '6.2 Data Protection and Security'];
    $b[] = ['p', "$S shall implement and maintain reasonable security measures to protect the confidentiality and integrity of all data and login credentials provided. This includes limiting access to only authorized personnel, using secure password management tools, and ensuring devices used to access the accounts are secure."];
    $b[] = ['sh', '6.3 Breach of Confidentiality'];
    $b[] = ['p', "In the event of any unauthorized access, data breach, or suspected leakage of confidential information provided by $B, $S shall promptly notify $B in writing. $S shall also be held responsible for any loss or damage incurred due to negligence or failure to safeguard such information, and appropriate legal or financial action may be taken based on the severity of the breach."];
    $b[] = ['sh', '6.4 Return or Destruction of Confidential Information'];
    $b[] = ['p', "Upon termination or expiration of this Agreement, $S shall return or destroy all confidential information shared by $B, including all account access details, creative assets, and communication records, within seven (7) days of the end date."];
    $b[] = ['sign'];
    return $b;
}
// Fingerprint of exactly what was signed (the document text plus the variable fields).
function agreement_hash(array $a): string {
    return hash('sha256', json_encode([agreement_blocks($a), $a['contact_email'], $a['id']], JSON_UNESCAPED_UNICODE));
}

// ---- HTML (sign page and preview)
function agreement_html(array $a, ?string $clientSigUrl = null, ?string $agencySigUrl = null): string {
    $A = agency_info();
    $o = '<article class="agdoc"><img class="ag-head" src="' . h(rtrim((string)cfg('app_url'), '/') . '/assets/agreement-header.jpg') . '" alt="">';
    foreach (agreement_blocks($a) as $bl) {
        switch ($bl[0]) {
            case 'title': $o .= '<h1>' . h($bl[1]) . '</h1>'; break;
            case 'date': $o .= '<p class="ag-date"><b>DATE</b> ' . h($bl[1]) . '</p>'; break;
            case 'h': $o .= '<h2>' . h($bl[1]) . '</h2>'; break;
            case 'sh': $o .= '<h3>' . h($bl[1]) . '</h3>'; break;
            case 'p': $o .= '<p>' . h($bl[1]) . '</p>'; break;
            case 'party': $o .= '<p class="ag-party">' . h($bl[1]); foreach ($bl[2] as [$t, $bold]) $o .= $bold ? '<b>' . h($t) . '</b>' : h($t); $o .= '</p>'; break;
            case 'ul': $o .= '<ul>'; foreach ($bl[1] as $li) $o .= '<li>' . h($li) . '</li>'; $o .= '</ul>'; break;
            case 'scope': $o .= '<ul class="ag-scope">'; foreach ($bl[1] as $it) { $o .= '<li>' . h($it['text']); if ($it['sub']) { $o .= '<ul>'; foreach ($it['sub'] as $s) $o .= '<li>' . h($s) . '</li>'; $o .= '</ul>'; } $o .= '</li>'; } $o .= '</ul>'; break;
            case 'sign':
                $o .= '<table class="ag-sigtable"><tr><th></th><th>' . h($a['company_name']) . ':</th><th>On behalf of ' . h($A['footer_name'] === 'THE DIFFERENCE DIGITAL PVT LTD' ? 'The Difference Digital Pvt Ltd' : $A['legal']) . ':</th></tr>'
                    . '<tr><td>Signature</td><td class="sigc">' . ($clientSigUrl ? '<img src="' . h($clientSigUrl) . '" alt="Client signature">' : '') . '</td><td class="sigc">' . ($agencySigUrl ? '<img src="' . h($agencySigUrl) . '" alt="Agency signature">' : '') . '</td></tr>'
                    . '<tr><td>Name</td><td>' . h((string)$a['client_name']) . '</td><td>' . h((string)($a['agency_signer'] ?: $A['signer'])) . '</td></tr>'
                    . '<tr><td>Designation</td><td>' . h((string)$a['client_title']) . '</td><td>' . h((string)($a['agency_title'] ?: $A['signer_title'])) . '</td></tr></table>';
                break;
        }
    }
    $o .= '<footer class="ag-foot"><b>' . h($A['footer_name']) . '</b><br>' . h($A['email']) . ' | ' . h($A['phone']) . '<br>' . h($A['footer_address']) . '</footer></article>';
    return $o;
}

// ---- PDF
function agreement_pdf(array $a): string {
    require_once __DIR__ . '/fpdf/fpdf.php';
    $A = agency_info();
    $enc = fn(string $s) => (string)iconv('UTF-8', 'windows-1252//TRANSLIT', str_replace(['​', ' '], ['', ' '], $s));
    $pdf = new class('P', 'pt', 'Letter') extends FPDF {
        public array $foot = []; public $encf;
        function Header() { $this->Image(APP_ROOT . '/assets/agreement-header.jpg', 0, 0, $this->GetPageWidth(), $this->GetPageWidth() * 272 / 2048); $this->SetY(108); }
        function Footer() {
            $w = $this->GetPageWidth();
            $this->SetY(-92); $this->SetDrawColor(120, 120, 120); $this->Line(72, $this->GetY(), $w - 72, $this->GetY());
            $this->SetY(-80); $this->SetFont('Helvetica', 'B', 7.5); $this->Cell(0, 10, ($this->encf)($this->foot[0]), 0, 1, 'C');
            $this->SetFont('Helvetica', '', 7.5); $this->SetTextColor(17, 85, 204); $this->Cell(0, 10, ($this->encf)($this->foot[1]), 0, 1, 'C');
            $this->SetTextColor(0, 0, 0); $this->Cell(0, 10, ($this->encf)($this->foot[2]), 0, 1, 'C');
            $this->SetFont('Helvetica', '', 6.5); $this->SetTextColor(140, 140, 140); $this->Cell(0, 9, ($this->encf)($this->foot[3] . ' · Page ' . $this->PageNo() . ' of {nb}'), 0, 0, 'C'); $this->SetTextColor(0, 0, 0);
        }
    };
    $pdf->encf = $enc;
    $pdf->foot = [$A['footer_name'], $A['email'] . ' | ' . $A['phone'], $A['footer_address'], 'Agreement ' . $a['id'] . ($a['doc_hash'] ? ' · ' . substr((string)$a['doc_hash'], 0, 16) : '')];
    $pdf->AliasNbPages(); $pdf->SetMargins(72, 108, 72); $pdf->SetAutoPageBreak(true, 100); $pdf->AddPage();
    $lh = 13.5; $W = $pdf->GetPageWidth() - 144;
    $para = function (string $t, float $indent = 0, string $style = '', float $size = 10.5, float $after = 6) use ($pdf, $enc, $lh) {
        $pdf->SetFont('Helvetica', $style, $size); $pdf->SetX(72 + $indent); $pdf->MultiCell($pdf->GetPageWidth() - 144 - $indent, $lh, $enc($t)); $pdf->Ln($after);
    };
    $bullet = function (string $t, float $indent, string $mark) use ($pdf, $enc, $lh) {
        $pdf->SetFont('Helvetica', '', 10.5); $y = $pdf->GetY();
        if ($y > $pdf->GetPageHeight() - 120) { $pdf->AddPage(); $y = $pdf->GetY(); }
        $pdf->SetXY(72 + $indent, $y); $pdf->Cell(14, $lh, $enc($mark));
        $pdf->SetXY(72 + $indent + 14, $y); $pdf->MultiCell($pdf->GetPageWidth() - 144 - $indent - 14, $lh, $enc($t)); $pdf->Ln(2);
    };
    $sigImg = function (?string $file, float $x, float $y, float $w, float $hh) use ($pdf) {
        if (!$file) return; $p = agreement_dir() . '/' . basename($file); if (!is_file($p)) return;
        [$iw, $ih] = getimagesize($p); $k = min($w / $iw, $hh / $ih); $pdf->Image($p, $x + ($w - $iw * $k) / 2, $y + ($hh - $ih * $k) / 2, $iw * $k, $ih * $k, 'PNG');
    };
    foreach (agreement_blocks($a) as $bl) {
        switch ($bl[0]) {
            case 'title': $pdf->SetLineWidth(.5); $pdf->Line(72, $pdf->GetY(), 72 + $W, $pdf->GetY()); $pdf->Ln(14); $pdf->SetFont('Helvetica', 'B', 12); $pdf->Cell(0, 16, $enc($bl[1]), 0, 1, 'C'); $pdf->Ln(14); break;
            case 'date': $pdf->SetFont('Helvetica', 'B', 10.5); $pdf->Cell(40, $lh, 'DATE'); $pdf->Cell(0, $lh, $enc($bl[1]), 0, 1); $pdf->Ln(8); break;
            case 'h': $pdf->Ln(4); $para($bl[1], 0, 'B', 10.5, 6); break;
            case 'sh': $pdf->Ln(2); $para($bl[1], 0, 'B', 10.5, 3); break;
            case 'p': $para($bl[1]); break;
            case 'party':
                $pdf->SetX(100); $pdf->SetFont('Helvetica', '', 10.5); $pdf->SetLeftMargin(100);
                $pdf->Write($lh, $enc($bl[1]));
                foreach ($bl[2] as [$t, $bold]) { $pdf->SetFont('Helvetica', $bold ? 'B' : '', 10.5); $pdf->Write($lh, $enc($t)); }
                $pdf->SetLeftMargin(72); $pdf->Ln($lh + 8); break;
            case 'ul': foreach ($bl[1] as $li) $bullet($li, 28, '•'); $pdf->Ln(4); break;
            case 'scope': foreach ($bl[1] as $it) { $bullet($it['text'], 48, '•'); foreach ($it['sub'] as $s) $bullet($s, 76, 'o'); $pdf->Ln(4); } break;
            case 'sign':
                if ($pdf->GetY() > $pdf->GetPageHeight() - 290) $pdf->AddPage();
                $pdf->Ln(16); $x = 120; $c1 = 80; $c2 = 160; $c3 = 175; $y = $pdf->GetY();
                $pdf->SetFont('Helvetica', '', 9.5);
                $row = function (array $cells, float $hh) use ($pdf, $x, $c1, $c2, $c3, $enc) {
                    $y = $pdf->GetY(); $xs = [$x, $x + $c1, $x + $c1 + $c2]; $ws = [$c1, $c2, $c3];
                    foreach ($cells as $i => $t) { $pdf->Rect($xs[$i], $y, $ws[$i], $hh); if ($t !== null) { $pdf->SetXY($xs[$i] + 4, $y + 4); $pdf->MultiCell($ws[$i] - 8, 11, $enc($t)); } }
                    $pdf->SetXY($x, $y + $hh);
                };
                $row(['', $a['company_name'] . ':', 'On behalf of The Difference Digital Pvt Ltd:'], 32);
                $sy = $pdf->GetY(); $row(['Signature', null, null], 70);
                $sigImg($a['client_sig'], $x + $c1 + 4, $sy + 4, $c2 - 8, 62); $sigImg($a['agency_sig'], $x + $c1 + $c2 + 4, $sy + 4, $c3 - 8, 62);
                $row(['Name', (string)$a['client_name'], (string)($a['agency_signer'] ?: $A['signer'])], 22);
                $row(['Designation', (string)$a['client_title'], (string)($a['agency_title'] ?: $A['signer_title'])], 22);
                break;
        }
    }
    // Signing record
    if ($a['client_signed_at'] || $a['agency_signed_at']) {
        $pdf->AddPage(); $pdf->SetFont('Helvetica', 'B', 12); $pdf->Cell(0, 18, 'Electronic signing record', 0, 1); $pdf->Ln(4);
        $rows = [
            ['Agreement', 'Social Media Agreement no. ' . $a['id'] . ' – ' . $a['brand_name'] . ' (' . $a['company_name'] . ')'],
            ['Document fingerprint (SHA-256)', (string)$a['doc_hash']],
            ['Signed for ' . $A['legal'], ($a['agency_signer'] ?: $A['signer']) . ', ' . ($a['agency_title'] ?: $A['signer_title']) . ' – ' . ($a['agency_signed_at'] ? date('j M Y, g:i a', strtotime($a['agency_signed_at'])) . ' (Sri Lanka time)' : '')],
            ['Sent to', trim(($a['contact_name'] ?: '') . ' <' . $a['contact_email'] . '>') . ($a['sent_at'] ? ' on ' . date('j M Y, g:i a', strtotime($a['sent_at'])) : '')],
            ['Signed for ' . $a['company_name'], trim($a['client_name'] . ', ' . $a['client_title'], ', ') . ($a['client_signed_at'] ? ' – ' . date('j M Y, g:i a', strtotime($a['client_signed_at'])) . ' (Sri Lanka time)' : '')],
            ['Client device', trim((string)$a['client_ip'] . ' · ' . mb_strimwidth((string)$a['client_agent'], 0, 150, '…'), ' ·')],
            ['How it was signed', 'Both parties signed electronically through ' . rtrim((string)cfg('app_url'), '/') . ' after reviewing the full agreement. The client confirmed they agree to sign electronically and that they are authorised to sign for ' . $a['company_name'] . '.'],
        ];
        foreach ($rows as [$k, $v]) { $pdf->SetFont('Helvetica', 'B', 9.5); $pdf->Cell(0, 13, $enc($k), 0, 1); $pdf->SetFont('Helvetica', '', 9.5); $pdf->MultiCell(0, 12.5, $enc($v)); $pdf->Ln(6); }
    }
    return $pdf->Output('S');
}

// Signature drawn in the browser (a PNG data URL) → saved file name
function save_signature_png(string $dataUrl, string $prefix): string {
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) throw new RuntimeException('Please draw your signature.');
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) > 1048576) throw new RuntimeException('That signature could not be read.');
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_PNG) throw new RuntimeException('That signature could not be read.');
    // Reject an empty pad: count dark-ish pixels
    $im = @imagecreatefromstring($bin); $ink = 0;
    if ($im) { $w = imagesx($im); $hh = imagesy($im); for ($x = 0; $x < $w; $x += 3) for ($y = 0; $y < $hh; $y += 3) { $c = imagecolorsforindex($im, imagecolorat($im, $x, $y)); if ($c['alpha'] < 100 && $c['red'] + $c['green'] + $c['blue'] < 500) $ink++; } }
    if ($ink < 15) throw new RuntimeException('Please draw your signature in the box.');
    $fn = $prefix . '-' . bin2hex(random_bytes(8)) . '.png';
    file_put_contents(agreement_dir() . '/' . $fn, $bin);
    return $fn;
}

// When the client signs: fingerprint, PDF, Drive copy, emails, alerts.
function agreement_complete(array $a): array {
    $a = agreement_get((int)$a['id']);
    $pdfBin = agreement_pdf($a);
    $fn = 'agreement-' . $a['id'] . '-' . bin2hex(random_bytes(4)) . '.pdf';
    file_put_contents(agreement_dir() . '/' . $fn, $pdfBin);
    q('UPDATE agreements SET pdf_file = ? WHERE id = ?', [$fn, $a['id']]);
    $name = agreement_pdf_name($a);
    // Copy to Google Drive: App folder / Client agreements
    if (drive_connected()) {
        try {
            $folder = setting('agreements_folder');
            if (!$folder) { $folder = drive_create_folder('Client agreements', drive_root_folder()); set_setting('agreements_folder', $folder); }
            $tmp = tempnam(sys_get_temp_dir(), 'ag'); file_put_contents($tmp, $pdfBin);
            $meta = drive_upload_to($folder, $tmp, $name, 'application/pdf'); @unlink($tmp);
            q('UPDATE agreements SET pdf_drive_id = ? WHERE id = ?', [$meta['id'] ?? null, $a['id']]);
        } catch (Throwable $e) { error_log('[agreement drive] ' . $e->getMessage()); }
    }
    $err = agreement_email_signed(agreement_get((int)$a['id']), $pdfBin, $name);
    foreach (rows("SELECT * FROM users WHERE role = 'admin' AND active = 1") as $ad) {
        alert_user($ad, $a['client_name'] . ' signed the ' . $a['brand_name'] . ' agreement. ' . ($err ? 'The email could not be sent: ' . $err . '.' : 'The signed PDF was emailed to ' . $a['contact_email'] . '.') . ' Next: set up the brand. ' . url('onboard', ['id' => $a['id']]));
    }
    return ['pdf' => $fn, 'email_error' => $err];
}
function agreement_pdf_name(array $a): string { return clean_name('Social Media Agreement - ' . $a['brand_name'] . ' - signed ' . date('Y-m-d', strtotime((string)$a['client_signed_at']))) . '.pdf'; }
// Emails the signed PDF to the client contact (and a copy to the agency). Returns an error message or null.
function agreement_email_signed(array $a, string $pdfBin, string $name): ?string {
    $A = agency_info();
    $body = '<p>Dear ' . h($a['client_name'] ?: ($a['contact_name'] ?: 'Sir/Madam')) . ',</p><p>Thank you for signing the Social Media Agreement for <b>' . h($a['brand_name']) . '</b>. A copy signed by both parties is attached for your records.</p>'
        . '<p>Period: ' . h(long_date($a['start_date'])) . ' to ' . h(long_date($a['end_date'])) . '<br>Monthly fee: ' . h(money_text($a)) . '</p><p>We look forward to working with you.</p><p>' . h($A['signer']) . '<br>' . h($A['signer_title']) . '<br>' . h($A['legal']) . '<br>' . h($A['email']) . ' | ' . h($A['phone']) . '</p>';
    $att = [['name' => $name, 'type' => 'application/pdf', 'data' => $pdfBin]];
    try {
        send_mail($a['contact_email'], 'Signed agreement: ' . $a['brand_name'] . ' Social Media Agreement', $body, $att, $A['email']);
        if ($A['email'] && strcasecmp($A['email'], (string)$a['contact_email']) !== 0)
            send_mail($A['email'], 'Signed: ' . $a['brand_name'] . ' Social Media Agreement (' . $a['company_name'] . ')', '<p>' . h($a['client_name']) . ' (' . h($a['client_title']) . ') signed the agreement for ' . h($a['brand_name']) . '. The signed copy is attached and was emailed to ' . h($a['contact_email']) . '.</p>', $att);
        q('UPDATE agreements SET emailed_at = NOW(), email_error = NULL WHERE id = ?', [$a['id']]);
        return null;
    } catch (Throwable $e) {
        q('UPDATE agreements SET email_error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 250), $a['id']]); error_log('[agreement email] ' . $e->getMessage());
        return $e->getMessage();
    }
}

// ---- Packages (pick one on the agreement form; it fills scope, platforms and the fee)
function seed_packages(): void {
    $dev = fn(array $extra) => "Content Development\n  Monthly Content Plan\n" . implode('', array_map(fn($x) => "  $x\n", $extra));
    $ig_tt = 'Instagram, TikTok'; $all = 'Facebook, Instagram, TikTok';
    $list = [];
    foreach ([['Basic', 65000, 6], ['Intermediate', 80000, 8], ['Pro', 95000, 10]] as [$n, $p, $r])
        $list[] = ['Reels packages', $n, $p, $ig_tt, "Platforms - Instagram, TikTok\n  $r Reels a month (Shoot, Edit & Posting)\n" . $dev(['Reels shoot', 'Reels editing', 'Posting', 'Page Management (Instagram & TikTok)']) . "Extra reels - LKR 8,500 per reel"];
    $list[] = ['Restaurant social media', 'Intermediate', 85000, $all, "Platforms - Facebook, Instagram, TikTok\n  14 Content a month (8 Posts | 6 Reels)\n  20 Stories\n" . $dev(['Design Posts', 'Story updates', 'Reels shoot (iPhone)', 'Social Media Management (Facebook, Instagram & TikTok)'])];
    $list[] = ['Restaurant social media', 'Pro', 110000, $all, "Platforms - Facebook, Instagram, TikTok\n  16 Content a month (10 Posts | 6 Reels)\n  30 Stories\n" . $dev(['Design Posts', 'Story updates', 'Reels shoot', 'Conceptual photoshoot (professional camera and photographer)', 'Social Media Management (Facebook, Instagram & TikTok)'])];
    $sm = [['Basic', 6, 4, 10], ['Intermediate', 8, 4, 20], ['Pro', 10, 6, 30]];
    foreach ([['Social media', [80000, 95000, 120000], false], ['Social media with ads', [120000, 135000, 160000], true]] as [$g, $prices, $ads])
        foreach ($sm as $i => [$n, $posts, $reels, $stories])
            $list[] = [$g, $n, $prices[$i], $all, "Platforms - Facebook, Instagram, TikTok\n  " . ($posts + $reels) . " Content a month ($posts Posts | $reels Reels)\n  $stories Stories\n" . rtrim($dev(['Design Posts', 'Story updates', 'Reels shoot', 'Page Management (Facebook, Instagram & TikTok)'])) . ($ads ? "\nAds Management\n  Meta Ads Management\n  TikTok Ads Management" : '')];
    foreach ($list as $i => [$g, $n, $p, $pl, $sc]) q('INSERT INTO packages (grp, name, price, platforms, scope, sort) VALUES (?, ?, ?, ?, ?, ?)', [$g, $n, $p, $pl, rtrim($sc), ($i + 1) * 10]);
}
function packages_all(bool $activeOnly = true): array { return rows('SELECT * FROM packages' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, id'); }
function package_label(array $p): string { return $p['grp'] . ' – ' . $p['name'] . ' (LKR ' . number_format((float)$p['price']) . ')'; }

function sigpad_html(string $name, string $label, bool $allowType = true): string {
    return '<div class="sigpad" data-sigpad><div class="sig-top"><span class="lbl">' . h($label) . '</span>'
        . ($allowType ? '<span class="sig-modes" role="group" aria-label="How to sign"><button type="button" data-mode="draw" aria-pressed="true">Draw</button><button type="button" data-mode="type" aria-pressed="false">Type</button></span>' : '')
        . '<button type="button" class="link" data-clear>Clear</button></div>'
        . '<div class="sig-area"><canvas aria-label="Signature box: draw your signature here"></canvas><span class="sig-hint" aria-hidden="true">Sign here</span><span class="sig-line" aria-hidden="true"></span></div>'
        . ($allowType ? '<input class="sig-typed" data-type type="text" placeholder="Type your full name" aria-label="Type your name to sign" autocomplete="name">' : '')
        . '<input type="hidden" name="' . h($name) . '"></div>';
}
function sig_data_url(?string $file): ?string {
    if (!$file) return null; $p = agreement_dir() . '/' . basename($file);
    return is_file($p) ? 'data:image/png;base64,' . base64_encode((string)file_get_contents($p)) : null;
}
function agreement_status(array $a): array {
    if ($a['status'] === 'signed') return $a['brand_id'] ? ['Active client', 'ok'] : ['Signed – set up the brand', 'go'];
    return ['draft' => ['Draft', 'muted'], 'sent' => [$a['viewed_at'] ? 'Opened by client' : 'Sent for signature', 'wait'], 'cancelled' => ['Cancelled', 'off']][$a['status']] ?? [$a['status'], 'muted'];
}
// Email the client the signing link (only when an email account is set up)
function agreement_send_link(array $a): void {
    $A = agency_info(); $link = agreement_link($a['token']);
    send_mail($a['contact_email'], 'Please sign: ' . $a['brand_name'] . ' Social Media Agreement',
        '<p>Dear ' . h($a['contact_name'] ?: 'Sir/Madam') . ',</p><p>Please find the Social Media Agreement between <b>' . h($a['company_name']) . '</b> and ' . h($A['legal']) . ' for <b>' . h($a['brand_name']) . '</b>. We have already signed it.</p>'
        . '<p><a href="' . h($link) . '" style="display:inline-block;background:#B91C1C;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold">Review and sign the agreement</a></p>'
        . '<p>Or open this link: ' . h($link) . '</p><p>Once you sign, a PDF copy signed by both parties will be emailed to you.</p><p>' . h($A['signer']) . '<br>' . h($A['signer_title']) . '<br>' . h($A['legal']) . '</p>', [], $A['email']);
}
