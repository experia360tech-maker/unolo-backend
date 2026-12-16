<?php

namespace App\Services;

use App\Models\AttendanceShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DailyReport
{
    public function __construct(private ReportDownload $download) {}

    public function generate(): void
    {
        if (! config('reports.daily_companies')) {
            return;
        }
        $date = now(AttendanceShift::ZONE)->subDay()->toDateString();
        foreach (DB::table('companies')->whereIn('id', config('reports.daily_companies'))->pluck('id') as $company) {
            $users = User::where('company_id', $company)->reportable()->select('id', 'name', 'is_active', 'company_id');
            $disk = Storage::disk('local');
            $disk->makeDirectory('reports');
            $target = $disk->path("reports/company-$company.csv");
            $tmp = $target.'.'.Str::uuid();
            $out = fopen($tmp, 'xb');
            if (! $out) {
                throw new RuntimeException('Cannot create report.');
            }
            try {
                $this->download->writeReport($out, $users, $date, $date, false);
                if (! fflush($out)) {
                    throw new RuntimeException('Cannot flush report.');
                }
                fclose($out);
                if (! rename($tmp, $target)) {
                    throw new RuntimeException('Cannot publish report.');
                }
            } finally {
                if (is_resource($out)) {
                    fclose($out);
                }
                if (is_file($tmp)) {
                    unlink($tmp);
                }
            }
        }
    }
}
