<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;

/**
 * Chronomètre de temps : un chronomètre par utilisateur, sur une tâche. À l'arrêt, le temps écoulé est enregistré
 * dans la feuille de temps de la tâche (à la date du démarrage). Démarrer sur une autre tâche arrête et enregistre
 * le chronomètre en cours.
 *
 * Stocké dans les préférences de l'utilisateur (gestionprojets / timer) : {taskId, projectId, startedAt}.
 */
class TimerService {
	/** En dessous, le temps n'est pas enregistré */
	public const MIN_SECONDS = 60;
	/** Au-delà (chronomètre oublié), la durée doit être confirmée par l'utilisateur */
	public const MAX_AUTO_HOURS = 12.0;

	public function __construct(
		private IConfig $config,
		private TaskService $tasks,
		private TimeService $times,
		private ITimeFactory $time,
	) {
	}

	/** Chronomètre en cours de l'utilisateur, ou null */
	public function current(string $userId): ?array {
		$raw = json_decode((string)$this->config->getUserValue($userId, 'gestionprojets', 'timer', ''), true);
		if (!is_array($raw) || empty($raw['taskId'])) {
			return null;
		}
		try {
			[$task, $project] = $this->tasks->requireTask((int)$raw['taskId'], $userId);
		} catch (\Throwable) {
			$this->config->deleteUserValue($userId, 'gestionprojets', 'timer');
			return null;
		}
		$started = (int)$raw['startedAt'];
		return [
			'taskId' => (int)$task->getId(),
			'taskTitle' => (string)$task->getTitle(),
			'projectId' => (int)$project->getId(),
			'projectName' => (string)$project->getName(),
			'projectColor' => (string)$project->getColor(),
			'startedAt' => $started,
			'elapsed' => max(0, $this->time->getTime() - $started),
		];
	}

	/**
	 * Démarre le chronomètre sur une tâche ; le chronomètre en cours (autre tâche) est arrêté et enregistré.
	 *
	 * @return array{timer: array|null, stopped: array|null}
	 */
	public function start(int $taskId, string $userId): array {
		$this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
		$stopped = null;
		$running = $this->current($userId);
		if ($running !== null) {
			if ($running['taskId'] === $taskId) {
				return ['timer' => $running, 'stopped' => null];
			}
			$stopped = $this->stop($userId);
		}
		$this->config->setUserValue($userId, 'gestionprojets', 'timer', (string)json_encode([
			'taskId' => $taskId,
			'startedAt' => $this->time->getTime(),
		]));
		return ['timer' => $this->current($userId), 'stopped' => $stopped];
	}

	/**
	 * Arrête le chronomètre et enregistre le temps.
	 *
	 * @param float|null $hours durée corrigée par l'utilisateur (sinon le temps écoulé)
	 * @return array{status: string, hours: float, entry?: array, taskId?: int}
	 *  status : recorded (enregistré), discarded (abandonné), short (moins d'une minute), confirm (trop long : à confirmer)
	 */
	public function stop(string $userId, ?float $hours = null, string $comment = '', bool $discard = false): array {
		$running = $this->current($userId);
		if ($running === null) {
			throw new ValidationException('Aucun chronomètre en cours');
		}
		$elapsedHours = round($running['elapsed'] / 3600, 2);
		if ($discard) {
			$this->clear($userId);
			return ['status' => 'discarded', 'hours' => $elapsedHours, 'taskId' => $running['taskId']];
		}
		if ($hours === null && $running['elapsed'] < self::MIN_SECONDS) {
			$this->clear($userId);
			return ['status' => 'short', 'hours' => 0.0, 'taskId' => $running['taskId']];
		}
		if ($hours === null && $elapsedHours > self::MAX_AUTO_HOURS) {
			return ['status' => 'confirm', 'hours' => $elapsedHours, 'taskId' => $running['taskId']];
		}
		$value = max(0.01, min(24.0, round($hours ?? $elapsedHours, 2)));
		$entry = $this->times->create($running['taskId'], $userId, [
			'hours' => $value,
			'date' => (new \DateTimeImmutable('@' . $running['startedAt']))->setTimezone($this->timezone($userId))->format('Y-m-d'),
			'comment' => trim($comment) !== '' ? trim($comment) : '⏱ Chronomètre',
		]);
		$this->clear($userId);
		return ['status' => 'recorded', 'hours' => $value, 'entry' => $entry, 'taskId' => $running['taskId']];
	}

	private function clear(string $userId): void {
		$this->config->deleteUserValue($userId, 'gestionprojets', 'timer');
	}

	private function timezone(string $userId): \DateTimeZone {
		$tz = $this->config->getUserValue($userId, 'core', 'timezone', '') ?: date_default_timezone_get();
		try {
			return new \DateTimeZone($tz);
		} catch (\Throwable) {
			return new \DateTimeZone('UTC');
		}
	}
}
