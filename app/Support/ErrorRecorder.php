<?php

namespace App\Support;

use App\Models\ErrorEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Keeps a queryable count of reported exceptions. Must never throw. */
class ErrorRecorder
{
    private static bool $recording = false;

    public static function record(Throwable $e): void
    {
        if (self::$recording) {
            return;
        }

        self::$recording = true;

        try {
            $location    = str_replace('\\', '/', str_replace(base_path() . DIRECTORY_SEPARATOR, '', $e->getFile())) . ':' . $e->getLine();
            $fingerprint = sha1($e::class . '|' . $location);
            $bucket      = Carbon::createFromTimestamp(intdiv(now()->getTimestamp(), 600) * 600, config('app.timezone'));

            DB::transaction(function () use ($e, $location, $fingerprint, $bucket) {
                $inserted = ErrorEvent::query()->insertOrIgnore([
                    'fingerprint'     => $fingerprint,
                    'bucket_at'       => $bucket,
                    'exception_class' => $e::class,
                    'location'        => $location,
                    'message'         => Redactor::clean($e->getMessage()),
                    'occurrences'     => 1,
                ]);

                if (! $inserted) {
                    ErrorEvent::where('fingerprint', $fingerprint)->where('bucket_at', $bucket)->increment('occurrences');
                }
            });
        } catch (Throwable) {
            // The database may be the thing that is broken. The log file still has the error.
        } finally {
            self::$recording = false;
        }
    }
}
