<?php
namespace OCA\TaskDeck\Controller;
use OCA\TaskDeck\Service\AttachmentRemakeService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataResponse;
use OCP\HTTP\Http;
use Exception;

class AttachmentRemakeController extends Controller {
    private AttachmentRemakeService $attachmentService;

    public function create(int $cardId): DataResponse {
        try {
            $file = $this->request->getUploadedFile('file');
            $attachment = $this->attachmentService->addAttachment($cardId, $file);
            
            return new DataResponse($attachment);
        } catch (Exception $e) {
            return new DataResponse(['error' => $e->getMessage()]);
        }
    }

    public function delete(int $cardId, int $attachmentId): DataResponse {
        try {
            $this->attachmentService->deleteAttachment($cardId, $attachmentId);
            return new DataResponse();
        } catch (Exception $e) {
            return new DataResponse(['error' => $e->getMessage()]);
        }
    }
}