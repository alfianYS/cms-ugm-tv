<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function __invoke(Request $request, MediaAsset $asset): StreamedResponse
    {
        Gate::authorize('view', $asset);
        abort_unless(Storage::disk('media')->exists($asset->path), 404);

        $stream = Storage::disk('media')->readStream($asset->path);
        abort_unless(is_resource($stream), 404);
        $size = Storage::disk('media')->size($asset->path);
        $start = 0;
        $end = max(0, $size - 1);
        $status = 200;
        if ($range = $request->header('Range')) {
            if (preg_match('/bytes=(\d*)-(\d*)/', $range, $matches)) {
                $start = $matches[1] === '' ? max(0, $size - (int) $matches[2]) : (int) $matches[1];
                $end = $matches[2] === '' ? $end : min($end, (int) $matches[2]);
                abort_if($start > $end || $start >= $size, 416);
                $status = 206;
            }
        }

        if ($start > 0) {
            fseek($stream, $start);
        }
        $length = $end - $start + 1;

        return response()->stream(function () use ($stream, $length): void {
            $remaining = $length;
            while ($remaining > 0 && ! feof($stream)) {
                $chunk = fread($stream, min(8192, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($stream);
        }, $status, [
            'Content-Type' => $asset->mime,
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => 'inline; filename="'.basename($asset->path).'"',
            ...($status === 206 ? ['Content-Range' => "bytes {$start}-{$end}/{$size}"] : []),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
