<?php
namespace OCA\TaskDeck\Service;

use OCP\Files\File;
use OCP\Share\IManager;
use OCP\Share\IShare;
use OCP\Constants;
use OCA\TaskDeck\Service\FilesService;
use OCP\Share\Exceptions\ShareNotFound;

class ShareService {
    private IManager $shareManager;
    private FilesService $filesService;
    private ?string $userId;

    public function __construct(
        IManager $shareManager,
        FilesService $filesService,
        ?string $userId
    ) {
        $this->shareManager = $shareManager;
        $this->filesService = $filesService;
        $this->userId = $userId;
    }

    public function shareFile(File $file, string $cardId): IShare {
        $share = $this->shareManager->newShare();
        $share->setNode($file)
              ->setShareType(0)
              ->setSharedBy($this->userId)
              ->setSharedWith($cardId)
              ->setPermissions(Constants::PERMISSION_READ);
              
        return $this->shareManager->createShare($share);
    }

    public function deleteShare(string $cardId, File $file): void {
		try {
			$shares = $this->shareManager->getSharesBy(
				$this->userId,
				IShare::TYPE_USER,
				$file,
				false,
				-1,
				0
			);
			
			foreach ($shares as $share) {
				if ($share->getSharedWith() === $cardId) {
					$this->shareManager->deleteShare($share);
					return;
				}
			}
		} catch (ShareNotFound $e) {
			// Le partage n'existe peut-être plus, on ignore l'erreur
		}
	}
}