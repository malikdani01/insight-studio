<?php
// fix352 — heartbeat helper for ONE running fetch job.
// Usage: php bin/fetch-heartbeat.php <jobId> <workerPid>
// Spawned detached by FetchJobService::spawnHeartbeat() when a worker
// claims a job. The long stages of runJob (Apify polling, second
// sources, covers) write no progress for minutes, so a LIVE worker
// looked dead to sweepStale() and the resume would run the same job
// twice (double Apify spend). This helper refreshes heartbeat_at
// every 30s while BOTH the worker process is alive AND the job is
// still 'running'. Worker dies (container restart/OOM/deploy) ->
// helper exits, heartbeat goes stale, sweepStale resumes the job.
// CLI only — never reachable from the web (bin/ is not under public/).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$jobId = (int)($argv[1] ?? 0);
$workerPid = (int)($argv[2] ?? 0);
if ($jobId <= 0 || $workerPid <= 0) { fwrite(STDERR, "usage: php bin/fetch-heartbeat.php <jobId> <workerPid>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
// Bound: a fetch job itself is bounded at 15 min (MAX_JOB_SECONDS);
// 20 min of heartbeats is more than enough, never loop forever.
$deadline = time() + 1200;
while (time() < $deadline) {
    // Worker process gone -> stop heartbeating so the resume sweep
    // can see the job as dead and requeue it.
    if (function_exists('posix_kill') && !@posix_kill($workerPid, 0)) break;
    try {
        $st = Database::pdo()->prepare(
            "UPDATE fetch_jobs SET heartbeat_at=datetime('now') WHERE id=? AND status='running'");
        $st->execute([$jobId]);
        if ($st->rowCount() === 0) break; // job finished/failed/requeued
    } catch (Throwable) {
        // Transient DB lock: next round retries; heartbeat window
        // is 180s, one missed 30s round is harmless.
    }
    sleep(30);
}
