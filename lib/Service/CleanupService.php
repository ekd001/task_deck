<?php

namespace OCA\TaskDeck\Service;

use OCP\IDBConnection;
use OCP\ILogger;

class CleanupService {
	private IDBConnection $db;
	private ILogger $logger;

	public function __construct(IDBConnection $db, ILogger $logger) {
		$this->db = $db;
		$this->logger = $logger;
	}

	/**
	 * Supprime toutes les tables liées à l'app task_deck
	 */
	public function cleanupDatabase(): void {
		try {
			$schema = $this->db->getSchema();
			$tables = [
				'taskdeck_boards'
			];

			foreach ($tables as $tableName) {
				if ($schema->hasTable($tableName)) {
					$this->db->prepare("DROP TABLE IF EXISTS `$tableName`")->execute();
					$this->logger->info("✅ Table supprimée : $tableName", ['app' => 'task_deck']);
				}
			}

			$this->logger->info("✅ Toutes les tables TaskDeck ont été supprimées avec succès.", ['app' => 'task_deck']);
		} catch (\Throwable $e) {
			$this->logger->error("❌ Erreur lors de la suppression des tables TaskDeck : " . $e->getMessage(), ['app' => 'task_deck']);
		}
	}
}
