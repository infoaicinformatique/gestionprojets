<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use Psr\Log\LoggerInterface;

/**
 * Synchronisation projet → Deck au fil de l'eau : quand une tâche liée à une carte change de titre,
 * de statut ou d'échéance, la carte du tableau associé est mise à jour (renommée, déplacée dans la colonne
 * du statut, marquée terminée, échéance). Les droits Deck de la personne qui agit s'appliquent.
 *
 * La synchronisation complète (étiquettes, affectations, nouvelles tâches) reste l'action
 * « Synchroniser avec Deck » du projet.
 */
class DeckPushService {
	/** Vrai pendant une mise à jour de Deck par l'application : les événements Deck correspondants sont ignorés. */
	public static bool $active = false;

	public function __construct(
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param string[] $changes champs modifiés de la tâche
	 */
	public function push(Project $project, Task $task, array $changes): void {
		if (self::$active || !$task->getDeckCardId() || !$project->getDeckBoardId()
			|| !$this->settings->get('deck_integration') || !$this->settings->get('deck_two_way')
			|| array_intersect($changes, ['title', 'status', 'endDate']) === []
			|| !class_exists('OCA\\Deck\\Service\\CardService')) {
			return;
		}
		self::$active = true;
		try {
			/** @psalm-suppress UndefinedClass */
			$cards = \OCP\Server::get('OCA\\Deck\\Service\\CardService');
			/** @psalm-suppress UndefinedClass */
			$cardMapper = \OCP\Server::get('OCA\\Deck\\Db\\CardMapper');
			/** @psalm-suppress UndefinedClass */
			$stackMapper = \OCP\Server::get('OCA\\Deck\\Db\\StackMapper');
			$cardId = (int)$task->getDeckCardId();
			$card = $cardMapper->find($cardId, false);
			if ((int)$card->getDeletedAt() > 0) {
				return;
			}
			if (in_array('title', $changes, true)) {
				$title = ($task->getType() === 'milestone' ? '◆ ' : '') . $task->getTitle();
				if ($title !== $card->getTitle()) {
					$cards->rename($cardId, $title);
				}
			}
			if (in_array('status', $changes, true)) {
				$wanted = $task->getStatus() === 'cancelled' ? 'done' : (string)$task->getStatus();
				$current = DeckSyncService::statusForStack((string)$stackMapper->find((int)$card->getStackId())->getTitle());
				if ($current !== $wanted) {
					foreach ($stackMapper->findAll((int)$project->getDeckBoardId()) as $stack) {
						if (!$stack->getDeletedAt() && DeckSyncService::statusForStack((string)$stack->getTitle()) === $wanted) {
							$cards->reorder($cardId, (int)$stack->getId(), (int)$task->getSortOrder());
							break;
						}
					}
				}
				$isDone = $card->getDone() instanceof \DateTimeInterface;
				if ($task->getStatus() === 'done' && !$isDone) {
					$cards->done($cardId);
				} elseif ($task->getStatus() !== 'done' && $task->getStatus() !== 'cancelled' && $isDone) {
					$cards->undone($cardId);
				}
			}
			if (in_array('endDate', $changes, true)) {
				/** @psalm-suppress UndefinedClass */
				\OCP\Server::get('OCA\\Deck\\Service\\PermissionService')->checkPermission($cardMapper, $cardId, 1); // Acl::PERMISSION_EDIT
				$card = $cardMapper->find($cardId, false);
				$card->setDuedate($task->getEndDate() ? new \DateTime($task->getEndDate() . ' 17:00:00') : null);
				$cardMapper->update($card);
			}
		} catch (\Throwable $e) {
			$this->logger->info('Mise à jour de la carte Deck impossible : ' . $e->getMessage());
		} finally {
			self::$active = false;
		}
	}
}
