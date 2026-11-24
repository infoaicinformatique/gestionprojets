<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Intégration Formulaires : chaque réponse au formulaire de demandes d'un projet crée une tâche.
 *
 * Les réponses sont lues dans les tables de l'application Formulaires (lecture seule) au moment
 * de l'événement FormSubmittedEvent, émis après leur enregistrement.
 */
class FormService {
	private const PRIORITIES = ['bass' => 0, 'faible' => 0, 'low' => 0, 'norm' => 1, 'moyen' => 1, 'medium' => 1,
		'haut' => 2, 'élev' => 2, 'high' => 2, 'urgent' => 3, 'critique' => 3, 'critical' => 3, 'bloqu' => 3];

	public function __construct(
		private ProjectMapper $projectMapper,
		private MemberMapper $memberMapper,
		private TaskService $tasks,
		private SettingsService $settings,
		private IDBConnection $db,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return list<array{id:int, text:string, type:string, answers:string[]}>
	 */
	private function readAnswers(int $formId, int $submissionId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'text', 'type', 'order')
			->from('forms_v2_questions')
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->orderBy('order', 'ASC');
		$questions = [];
		$res = $qb->executeQuery();
		while ($row = $res->fetch()) {
			$questions[(int)$row['id']] = ['id' => (int)$row['id'], 'text' => (string)$row['text'], 'type' => (string)$row['type'], 'answers' => []];
		}
		$res->closeCursor();

		$qb = $this->db->getQueryBuilder();
		$qb->select('question_id', 'text')
			->from('forms_v2_answers')
			->where($qb->expr()->eq('submission_id', $qb->createNamedParameter($submissionId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		$res = $qb->executeQuery();
		while ($row = $res->fetch()) {
			$qid = (int)$row['question_id'];
			if (isset($questions[$qid])) {
				$questions[$qid]['answers'][] = (string)$row['text'];
			}
		}
		$res->closeCursor();
		return array_values($questions);
	}

	/**
	 * Construit les champs de la tâche à partir des réponses.
	 */
	public static function buildTask(array $questions, string $formTitle): array {
		$title = null;
		$priority = null;
		$endDate = null;
		$email = null;
		$lines = [];
		foreach ($questions as $q) {
			$answer = trim(implode(', ', array_filter($q['answers'], static fn ($a) => trim($a) !== '')));
			if ($answer === '') {
				continue;
			}
			$label = mb_strtolower($q['text']);
			if ($title === null && in_array($q['type'], ['short', 'long'], true)
				&& preg_match('/objet|titre|sujet|intitul|title|subject|demande/u', $label)) {
				$title = $answer;
			}
			if ($priority === null && preg_match('/priorit|urgence|importance|priority/u', $label)) {
				foreach (self::PRIORITIES as $needle => $value) {
					if (str_contains(mb_strtolower($answer), $needle)) {
						$priority = $value;
						break;
					}
				}
			}
			if ($endDate === null && in_array($q['type'], ['date', 'datetime'], true)) {
				$d = substr($answer, 0, 10);
				if (SchedulingService::isValidDate($d)) {
					$endDate = $d;
				}
			}
			if ($email === null && filter_var($answer, FILTER_VALIDATE_EMAIL) && preg_match('/mail|courriel|adresse|contact/u', $label)) {
				$email = $answer;
			}
			$lines[] = '**' . $q['text'] . '**' . "\n" . $answer;
		}
		if ($title === null) {
			foreach ($questions as $q) {
				if (in_array($q['type'], ['short', 'long'], true) && $q['answers'] && trim($q['answers'][0]) !== '') {
					$title = trim($q['answers'][0]);
					break;
				}
			}
		}
		$title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$title) ?? ''), 0, 200);
		return array_filter([
			'title' => $title !== '' ? $title : 'Demande : ' . $formTitle,
			'description' => implode("\n\n", $lines) . "\n\n_Créée à partir d'une réponse au formulaire « " . $formTitle . ' »._',
			'priority' => $priority,
			'endDate' => $endDate,
			'requesterEmail' => $email,
		], static fn ($v) => $v !== null);
	}

	/**
	 * Traite une réponse : une tâche est créée dans chaque projet lié à ce formulaire.
	 */
	public function handleSubmission(int $formId, string $formTitle, int $submissionId, string $submitter): int {
		if (!$this->settings->get('forms_integration')) {
			return 0;
		}
		$created = 0;
		foreach ($this->projectMapper->findByFormId($formId) as $project) {
			if ($project->getArchived()) {
				continue;
			}
			try {
				$input = self::buildTask($this->readAnswers($formId, $submissionId), $formTitle);
				$this->tasks->createFromSubmission($project, $submitter, $input, $formTitle, $submissionId);
				$created++;
			} catch (\Throwable $e) {
				$this->logger->error('Création de tâche depuis le formulaire impossible : ' . $e->getMessage(), ['exception' => $e]);
			}
		}
		return $created;
	}
}
