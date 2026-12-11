<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\MediaType;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaUploadService
{
    public function replace(ContentRequest $request, UploadedFile $file): MediaAsset
    {
        if (! in_array($request->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true)) {
            throw ValidationException::withMessages(['media' => 'Media hanya dapat diunggah pada draft atau permintaan revisi.']);
        }

        $mime = $file->getMimeType();
        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = [
            'jpg' => ['image/jpeg', MediaType::Image],
            'jpeg' => ['image/jpeg', MediaType::Image],
            'png' => ['image/png', MediaType::Image],
            'mp4' => ['video/mp4', MediaType::Video],
        ];
        if (! isset($allowed[$extension]) || $mime !== $allowed[$extension][0]) {
            throw ValidationException::withMessages(['media' => 'Jenis file tidak cocok dengan isi file yang diizinkan.']);
        }

        $type = $allowed[$extension][1];
        $configKey = $type === MediaType::Video ? 'media.max_video_mb' : 'media.max_image_mb';
        $defaultMax = $type === MediaType::Video ? 200 : 10;
        $maxMb = (int) config($configKey, env($type === MediaType::Video ? 'MEDIA_MAX_VIDEO_MB' : 'MEDIA_MAX_IMAGE_MB', $defaultMax));
        if ($file->getSize() > $maxMb * 1024 * 1024) {
            throw ValidationException::withMessages(['media' => 'Ukuran file melebihi batas yang diizinkan.']);
        }

        $size = $file->getSize();
        $hash = hash_file('sha256', $file->getRealPath());
        $name = (string) Str::uuid().'.'.$extension;

        return DB::transaction(function () use ($request, $file, $type, $mime, $size, $hash, $name): MediaAsset {
            $lockedRequest = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if (! in_array($lockedRequest->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true)) {
                throw ValidationException::withMessages(['media' => 'Media hanya dapat diunggah pada draft atau permintaan revisi.']);
            }

            // Persist soft deletion before inserting, to satisfy the PostgreSQL partial unique index.
            $lockedRequest->mediaAssets()->whereNull('deleted_at')->update(['deleted_at' => now()]);

            $path = $file->storeAs('content', $name, 'media');
            if (! $path) {
                throw ValidationException::withMessages(['media' => 'File gagal disimpan.']);
            }

            return $lockedRequest->mediaAssets()->create([
                'type' => $type,
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'mime' => $mime,
                'size_bytes' => $size,
                'duration_seconds' => null,
                'checksum_sha256' => $hash,
            ]);
        });
    }
}
