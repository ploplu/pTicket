<?php

namespace App\Http\Controllers\Admin;

use App\Support\FailedJobs;
use App\Support\JobLogReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Administration → Jobs log: the background jobs log, one day at a time.
 */
class JobLogController extends AdminController
{
    public const PER_PAGE = 100;

    public function index(Request $request, JobLogReader $reader, FailedJobs $failedJobs): View
    {
        $filters = $request->validate([
            'day' => ['nullable', 'date_format:Y-m-d'],
            'level' => ['nullable', 'in:all,warning,error'],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        $files = $reader->files();
        $day = $filters['day'] ?? null;
        $day = isset($files[$day]) ? $day : array_key_first($files);
        $level = $filters['level'] ?? 'all';
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        $read = $day ? $reader->read($day) : ['entries' => [], 'truncated' => false];
        $entries = array_values(array_filter($read['entries'], function (array $entry) use ($level, $search) {
            if ($level === 'warning' && ! in_array($entry['level'], JobLogReader::WARNING_LEVELS, true)) {
                return false;
            }
            if ($level === 'error' && ! in_array($entry['level'], JobLogReader::ERROR_LEVELS, true)) {
                return false;
            }

            return $search === '' || str_contains(mb_strtolower($entry['message'].' '.json_encode($entry['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $search);
        }));

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            array_slice($entries, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            count($entries),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.job-log.index', [
            'failed' => $failedJobs->open(),
            'files' => $files,
            'day' => $day,
            'entries' => $paginator,
            'truncated' => $read['truncated'],
            'filters' => ['level' => $level, 'q' => (string) ($filters['q'] ?? '')],
        ]);
    }

    /** Removes one failed job: it has been dealt with. */
    public function forgetFailed(string $id, FailedJobs $failedJobs): RedirectResponse
    {
        abort_unless($failedJobs->forget($id), 404);
        $this->audit('failed_job.removed', null, ['id' => $id]);

        return back()->with('status', __('admin.job_log.failed_removed'));
    }

    public function flushFailed(FailedJobs $failedJobs): RedirectResponse
    {
        $count = $failedJobs->openCount();
        $failedJobs->flush();
        $this->audit('failed_job.removed_all', null, ['count' => $count]);

        return back()->with('status', __('admin.job_log.failed_all_removed'));
    }

    public function download(string $day, JobLogReader $reader): BinaryFileResponse
    {
        $path = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? $reader->path($day) : null;
        abort_if($path === null, 404);

        return response()->download($path, "jobs-{$day}.log", ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
