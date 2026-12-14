<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\Decision;
use App\Events\ContentStatusChanged;
use App\Models\ContentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentWorkflowService
{
    public function transition(ContentRequest $request, ContentStatus $to, ?User $actor = null, ?string $note = null): ContentRequest
    {
        return DB::transaction(function () use ($request, $to, $actor, $note) {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $from = $locked->status;
            $systemClosure = $from === ContentStatus::RevisionRequested && $to === ContentStatus::Cancelled && $actor === null;
            $actor ??= $systemClosure ? $locked->requester : null;
            if (! $actor instanceof User) {
                throw ValidationException::withMessages(['status' => 'Aktor wajib ditentukan untuk transisi ini.']);
            }
            $this->assertAllowed($locked, $to, $actor, $note, $systemClosure);

            if ($to === ContentStatus::UnderReview) {
                $locked->reviewed_by = $actor->getKey();
            } elseif ($to === ContentStatus::Submitted) {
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

            activity()->performedOn($locked)->causedBy($systemClosure ? null : $actor)->withProperties([
                'old_status' => $from->value, 'new_status' => $to->value, 'note' => $note,
                'actor_type' => $systemClosure ? 'system' : 'user',
            ])->log('Content status changed');
            event(new ContentStatusChanged($locked->fresh(), $from->value, $to->value, $actor));

            return $locked->refresh();
        });
    }

    private function assertAllowed(ContentRequest $request, ContentStatus $to, User $actor, ?string $note, bool $systemClosure = false): void
    {
        $from = $request->status;
        $owner = (int) $request->user_id === (int) $actor->getKey();
        $role = fn (string $name): bool => $actor->hasRole($name);
        $valid = $systemClosure
            || match ([$from, $to]) {
                [ContentStatus::Draft, ContentStatus::Submitted],
                [ContentStatus::RevisionRequested, ContentStatus::Submitted] => $owner && $role('pengaju'),
                [ContentStatus::Approved, ContentStatus::Submitted],
                [ContentStatus::Scheduled, ContentStatus::Submitted],
                [ContentStatus::Published, ContentStatus::Submitted] => $owner && $role('pengaju'),
                [ContentStatus::Draft, ContentStatus::Cancelled],
                [ContentStatus::Submitted, ContentStatus::Cancelled],
                [ContentStatus::UnderReview, ContentStatus::Cancelled],
                [ContentStatus::Approved, ContentStatus::Cancelled] => $owner && $role('pengaju'),
                [ContentStatus::RevisionRequested, ContentStatus::Cancelled] => $systemClosure,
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
                [ContentStatus::Approved, ContentStatus::UnderReview],
                [ContentStatus::Scheduled, ContentStatus::UnderReview],
                [ContentStatus::Published, ContentStatus::UnderReview] => $owner && $role('pengaju'),
                default => false,
            };

        if (! $valid) {
            throw ValidationException::withMessages(['status' => 'Transisi status tidak diizinkan.']);
        }
        if ($to === ContentStatus::Submitted && $from === ContentStatus::Draft && (! filled($request->title) || ! $request->mediaAssets()->exists())) {
            throw ValidationException::withMessages(['status' => 'Permintaan harus memiliki judul dan satu media sebelum dikirim.']);
        }
        if (in_array($to, [ContentStatus::Rejected, ContentStatus::RevisionRequested], true) && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Alasan atau catatan wajib diisi.']);
        }
    }
}
