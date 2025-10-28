<?php

namespace OCA\TaskDeck\Service;

use OCP\Files\IRootFolder;
use OCP\IUserManager;
use OCA\TaskDeck\Service\ConfigService;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;

class FilesService {
    private IRootFolder $rootFolder;
    private IUserManager $userManager;
    private ?string $userId;
    private ConfigService $configService;

    public function __construct(
        IRootFolder $rootFolder,
        IUserManager $userManager,
        ConfigService $configService,
        ?string $userId
    ) {
        $this->rootFolder = $rootFolder;
        $this->userManager = $userManager;
        $this->configService = $configService;
        $this->userId = $userId;
    }

    public function getAttachmentFolder(): Folder {
        $userFolder = $this->rootFolder->getUserFolder($this->userId);
        try {
            $folder = $userFolder->get($this->configService->getAttachmentFolder());
        } catch (NotFoundException $e) {
            $folder = $userFolder->newFolder($this->configService->getAttachmentFolder());
        }
        return $folder;
    }
}