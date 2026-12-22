<?php

namespace App\Console\Commands;

use App\Models\DownloadExport;
use App\Models\StagedUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class Cleanup extends Command
{
    protected $signature = 'cv:cleanup';

    protected $description = 'Delete expired ZIP downloads, abandoned uploads and temporary files';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        DownloadExport::where('expires_at', '<', now())->orWhere(fn ($q) => $q->whereNull('expires_at')->where('created_at', '<', now()->subDays(2)))
            ->get()->each(function ($export) use ($disk) {
                $export->path && $disk->delete($export->path);
                $export->delete();
            });
        StagedUpload::where('created_at', '<', now()->subDays(3))->whereHas('batch', fn ($q) => $q->where('status', 'draft'))->get()->each(function ($upload) use ($disk) {
            $disk->delete($upload->path);
            $upload->delete();
        });

        $old = now()->subDay()->getTimestamp();
        foreach ([...glob(storage_path('app/private/chunks/*/*'), GLOB_ONLYDIR), ...glob(storage_path('app/private/tmp/*'), GLOB_ONLYDIR)] as $dir) {
            if (filemtime($dir) < $old) {
                File::deleteDirectory($dir);
            }
        }

        return self::SUCCESS;
    }
}
