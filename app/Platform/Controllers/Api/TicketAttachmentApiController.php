<?php

declare(strict_types=1);

namespace App\Platform\Controllers\Api;

use App\Http\Controller;
use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\User;
use App\Platform\Actions\RegisterAttachmentUploadAction;
use App\Platform\Actions\ReopenTicketOnReporterReplyAction;
use App\Platform\Actions\RequestAttachmentUploadAction;
use App\Platform\Actions\ResolveTicketAttachmentEmulatorAction;
use App\Platform\Enums\AttachmentKind;
use App\Platform\Requests\RegisterAttachmentUploadRequest;
use App\Platform\Requests\RequestAttachmentUploadRequest;
use App\Support\Attachments\AttachmentStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class TicketAttachmentApiController extends Controller
{
    public function requestUpload(
        RequestAttachmentUploadRequest $request,
        Ticket $ticket,
        RequestAttachmentUploadAction $requestUpload,
    ): JsonResponse {
        $this->authorize('createAttachments', $ticket);

        /** @var User $user */
        $user = $request->user();

        try {
            $upload = $requestUpload->execute(
                $ticket,
                $user,
                $request->string('fileName')->toString(),
                $request->integer('sizeBytes'),
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e);
        }

        return response()->json($upload);
    }

    /**
     * Authorization runs when requesting the upload URL rather than here.
     * Ownership is still verified on the pending upload, which lets an in-flight
     * upload finish even if the ticket is resolved before registration completes.
     */
    public function store(
        RegisterAttachmentUploadRequest $request,
        Ticket $ticket,
        RegisterAttachmentUploadAction $registerUpload,
        ReopenTicketOnReporterReplyAction $reopenTicket,
        ResolveTicketAttachmentEmulatorAction $resolveEmulator,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $isReporter = $user->id === $ticket->reporter_id;
        $emulator = $resolveEmulator->execute($ticket, $user);

        try {
            $registerUpload->execute(
                attachable: $ticket,
                uploader: $user,
                uploadId: $request->integer('uploadId'),
                kind: AttachmentKind::from($request->string('kind')->toString()),
                emulatorId: $emulator['emulatorId'],
                emulatorVersion: $emulator['emulatorVersion'],
                emulatorCore: $emulator['emulatorCore'],
                shouldLimitUploaderToOneFile: !$isReporter,
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e);
        }

        // Uploading an attachment counts as a reporter reply when the ticket is awaiting feedback.
        $reopenTicket->execute($ticket->refresh(), $user);

        return response()->json(['success' => true]);
    }

    public function destroy(
        Request $request,
        Ticket $ticket,
        Attachment $attachment,
        AttachmentStorage $storage,
    ): JsonResponse {
        $this->authorize('delete', $attachment);

        /** @var User $user */
        $user = $request->user();

        // We intentionally drop the row before removing the file from the bucket.
        // We don't want orphaned download links in our database.
        $attachment->delete();

        try {
            $storage->delete($attachment->storage_key);
        } catch (Throwable $e) {
            report($e);
        }

        activity()
            ->causedBy($user)
            ->performedOn($attachment)
            ->withProperties($attachment->only(['attachable_type', 'attachable_id', 'file_name', 'size_bytes']))
            ->event('deleted')
            ->log('deleted');

        return response()->json(['success' => true]);
    }

    private function errorResponse(ValidationException $e): JsonResponse
    {
        return response()->json([
            'error' => collect($e->errors())->flatten()->first(),
        ], 422);
    }
}
