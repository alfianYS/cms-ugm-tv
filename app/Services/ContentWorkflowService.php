<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\Decision;
use App\Models\ContentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentWorkflowService
{
    public function transition(ContentRequest $request, ContentStatus $to, User $actor, ?string $note = null): ContentRequest
    {
        return DB::transaction(function () use ($request, $to, $actor, $note) {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $from = $locked->status;
            $this->assertAllowed($locked, $to, $actor, $note);

            if ($to === ContentStatus::UnderReview) {
                $locked->reviewed_by = $actor->getKey();
            } elseif ($from === ContentStatus::UnderReview && $to === ContentStatus::Submitted) {
                $locked->reviewed_by = null;
            } elseif (in_array($to, [ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested], true)) {
                $locked->reviewed_by = null;
            }

            if ($to === ContentStatus::RevisionRequested) {
                $locked->revision_requested_at = now();
            } elseif ($from === ContentStatus::RevisionRequested && $to === ContentStatus::Submitted) {
                $locked->revision_requested_at = null;
            }

            $locked->status = $to;
            $locked->save();

            if (in_array($to, [ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested], true)) {
                $round = (int) $locked->approvals()->max('round') + 1;
                $locked->approvals()->create([
                    'round' => $round,
                    'decision' => match ($to) {
                        ContentStatus::Approved => Decision::Approved,
                        ContentStatus::Rejected => Decision::Rejected,
                        default => Decision::RevisionRequested,
                    },
                    'note' => $note,
                    'decided_by' => $actor->getKey(),
                    'decided_at' => now(),
                ]);
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->withProperties(['old_status' => $from->value, 'new_status' => $to->value, 'note' => $note])
                ->log('Content status changed');

            return $locked->refresh();
        });
    }

    private function assertAllowed(ContentRequest $request, ContentStatus $to, User $actor, ?string $note): void
    {
        $from = $request->status;
        $owner = (int) $request->user_id === (int) $actor->getKey();
        $role = fn (string $name): bool => $actor->hasRole($name);
        $valid = match ([$from, $to]) {
            [ContentStatus::Draft, ContentStatus::Submitted],
            [ContentStatus::RevisionRequested, ContentStatus::Submitted] => $owner && $role('pengaju'),
            [ContentStatus::Draft, ContentStatus::Cancelled],
            [ContentStatus::Submitted, ContentStatus::Cancelled],
            [ContentStatus::UnderReview, ContentStatus::Cancelled],
            [ContentStatus::RevisionRequested, ContentStatus::Cancelled],
            [ContentStatus::Approved, ContentStatus::Cancelled] => $owner && $role('pengaju'),
            [ContentStatus::Submitted, ContentStatus::UnderReview] => $role('approver') && ! $owner,
            [ContentStatus::UnderReview, ContentStatus::Submitted] => ($request->reviewed_by === $actor->getKey() && $role('approver')) || $role('admin'),
            [ContentStatus::UnderReview, ContentStatus::Approved] => $request->reviewed_by === $actor->getKey() && $role('approver') && ! $owner,
            [ContentStatus::UnderReview, ContentStatus::Rejected],
            [ContentStatus::UnderReview, ContentStatus::RevisionRequested] => $request->reviewed_by === $actor->getKey() && $role('approver') && ! $owner && filled($note),
            [ContentStatus::Approved, ContentStatus::Scheduled],
            [ContentStatus::Expired, ContentStatus::Scheduled] => $role('operator'),
            [ContentStatus::Scheduled, ContentStatus::Published] => $role('operator'),
            [ContentStatus::Published, ContentStatus::Expired] => $role('operator') || $role('admin'),
            [ContentStatus::Scheduled, ContentStatus::Approved],
            [ContentStatus::Published, ContentStatus::Approved] => $role('operator'),
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages(['status' => 'Transisi status tidak diizinkan.']);
        }

        if ($to === ContentStatus::Submitted && $from === ContentStatus::Draft && (! filled($request->title) || ! $request->mediaAssets()->exists())) {
            throw ValidationException::withMessages(['status' => 'Permintaan harus memiliki judul dan satu media sebelum dikirim.']);
        }

        if ($to === ContentStatus::Rejected && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Alasan wajib diisi.']);
        }
    }
}
