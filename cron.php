<?php
declare(strict_types=1);
// Run by a cPanel cron job every few minutes: publishes scheduled Facebook and Instagram posts,
// and checks PostZen. It can't be opened from a web browser.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); }
require __DIR__ . '/lib/bootstrap.php';
migrate();
set_setting('cron_seen_at', (string)time());
try { auto_submits(); } catch (Throwable $e) { error_log('[cron auto submit] ' . $e->getMessage()); }
try { hold_reminders(true); } catch (Throwable $e) { error_log('[cron hold] ' . $e->getMessage()); }
try { social_run(true); } catch (Throwable $e) { error_log('[cron social] ' . $e->getMessage()); }
try { tt_refresh_tokens(); } catch (Throwable $e) { error_log('[cron tt] ' . $e->getMessage()); }
try { ig_refresh_tokens(); } catch (Throwable $e) { error_log('[cron ig] ' . $e->getMessage()); }
try { pz_sync(true); } catch (Throwable $e) { error_log('[cron postzen] ' . $e->getMessage()); }
