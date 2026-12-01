<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\AttachmentMapper;
use OCA\GestionProjets\Db\Equipment;
use OCA\GestionProjets\Db\EquipmentMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Report;
use OCA\GestionProjets\Db\ReportMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Pdf\SimplePdf;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use OCP\Files\File;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Rapports d'intervention : rédigés sur le téléphone en fin d'intervention (travaux, pièces, temps, photos avant et
 * après), signés par le client au doigt, puis transformés en PDF rangé avec la tâche, envoyé au client par e-mail et
 * rattaché à l'équipement concerné. Un rapport signé n'est plus modifiable.
 */
class InterventionReportService {
	private const MARGIN = 40.0;
	private const BLUE = [0.0, 0.51, 0.79];
	private const GRAY = [0.45, 0.45, 0.45];
	private const MAX_PHOTOS = 12;

	public function __construct(
		private ReportMapper $mapper,
		private TaskService $tasks,
		private PermissionService $permissions,
		private EquipmentMapper $equipmentMapper,
		private AttachmentMapper $attachmentMapper,
		private AttachmentService $attachments,
		private FolderService $folders,
		private PrincipalService $principals,
		private EventService $events,
		private IMailer $mailer,
		private Defaults $defaults,
		private IUserManager $userManager,
		private IFactory $l10nFactory,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private IConfig $config,
	) {
	}

	/** Date et heure dans le fuseau de l'utilisateur */
	private function fmt(int $ts, string $format, string $userId): string {
		$tz = (string)$this->config->getUserValue($userId, 'core', 'timezone', '') ?: date_default_timezone_get();
		try {
			$zone = new \DateTimeZone($tz);
		} catch (\Throwable) {
			$zone = new \DateTimeZone('UTC');
		}
		return (new \DateTimeImmutable('@' . $ts))->setTimezone($zone)->format($format);
	}

	/** Rapports d'une tâche (les plus récents d'abord) */
	public function forTask(int $taskId, string $userId): array {
		$this->tasks->requireTask($taskId, $userId);
		return array_map([$this, 'serialize'], array_reverse($this->mapper->findBy('task_id', $taskId)));
	}

	/** Rapports d'un équipement (accès déjà contrôlé par l'appelant) */
	public function forEquipment(int $equipmentId): array {
		return array_map([$this, 'serialize'], array_reverse($this->mapper->findBy('equipment_id', $equipmentId)));
	}

	/**
	 * Crée le rapport signé, son PDF, et selon les options : temps saisi, tâche terminée, envoi au client.
	 *
	 * @param array{workDone?: string, parts?: array, hours?: float|string|null, photosBefore?: int[], photosAfter?: int[],
	 *              clientName?: string, clientEmail?: string, clientAbsent?: bool, signature?: string, signedAt?: int,
	 *              logTime?: bool, markDone?: bool, sendToClient?: bool} $input
	 */
	public function create(int $taskId, string $userId, array $input): array {
		/** @var Task $task */
		/** @var Project $project */
		[$task, $project] = $this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
		if ($project->getArchived()) {
			throw new ValidationException('Projet archivé');
		}
		$workDone = trim((string)($input['workDone'] ?? ''));
		if ($workDone === '') {
			throw new ValidationException('Décrivez les travaux réalisés');
		}
		$absent = !empty($input['clientAbsent']);
		$clientName = mb_substr(trim((string)($input['clientName'] ?? '')), 0, 255);
		$clientEmail = trim((string)($input['clientEmail'] ?? ''));
		if ($clientEmail !== '' && !$this->mailer->validateMailAddress($clientEmail)) {
			throw new ValidationException('Adresse e-mail du client invalide');
		}
		$signature = null;
		if (!$absent) {
			if ($clientName === '') {
				throw new ValidationException('Indiquez le nom du signataire');
			}
			$signature = self::signatureJpeg((string)($input['signature'] ?? ''));
			if ($signature === null) {
				throw new ValidationException('Signature du client manquante');
			}
		}
		$hours = isset($input['hours']) && $input['hours'] !== '' && $input['hours'] !== null
			? round((float)str_replace(',', '.', (string)$input['hours']), 2) : null;
		if ($hours !== null && ($hours < 0 || $hours > 24)) {
			throw new ValidationException('Durée invalide (0 à 24 h)');
		}
		$now = $this->time->getTime();
		// Heure de signature donnée par le téléphone (rapport signé hors connexion), dans une limite raisonnable
		$signedAt = (int)($input['signedAt'] ?? 0);
		if ($signedAt < $now - 30 * 86400 || $signedAt > $now + 300) {
			$signedAt = $now;
		}

		$r = new Report();
		$r->setProjectId((int)$project->getId());
		$r->setTaskId((int)$task->getId());
		$r->setEquipmentId($task->getEquipmentId() ? (int)$task->getEquipmentId() : null);
		$r->setNumber($this->nextNumber($project, $signedAt));
		$r->setAuthor($userId);
		$r->setWorkDone(mb_substr($workDone, 0, 10000));
		$r->setParts((string)json_encode(self::parts($input['parts'] ?? []), JSON_UNESCAPED_UNICODE));
		$r->setHours($hours);
		$r->setPhotosBefore((string)json_encode($this->photoIds($project, $input['photosBefore'] ?? [])));
		$r->setPhotosAfter((string)json_encode($this->photoIds($project, $input['photosAfter'] ?? [])));
		$r->setClientName($clientName !== '' ? $clientName : null);
		$r->setClientEmail($clientEmail !== '' ? $clientEmail : null);
		$r->setClientAbsent($absent);
		$r->setSignature($signature !== null ? base64_encode($signature) : null);
		$r->setSignedAt($signedAt);
		$r->setCreatedAt($now);
		$r = $this->mapper->insert($r);

		// PDF rangé avec la tâche (dossier du projet), visible dans ses pièces jointes
		try {
			$pdf = $this->buildPdf($r, $project, $task, $userId);
			$folder = $this->folders->getAttachmentFolder($project, $task);
			$file = $folder->newFile($folder->getNonExistingName($this->fileName($r)), $pdf);
			$att = $this->attachments->recordNode($project, $task, $userId, $file, (string)$project->getFolderOwner());
			$r->setPdfFileId((int)$file->getId());
			$r->setPdfAttachmentId((int)$att['id']);
			$r = $this->mapper->update($r);
		} catch (\Throwable $e) {
			$this->logger->error('Rapport d\'intervention ' . $r->getNumber() . ' : PDF non créé : ' . $e->getMessage(), ['exception' => $e]);
		}

		try {
			\OCP\Server::get(StockService::class)->consumeForReport($r, json_decode((string)$r->getParts(), true) ?: [], $userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Rapport ' . $r->getNumber() . ' : stock non mis à jour : ' . $e->getMessage());
		}
		$this->events->log($project, $task, $userId, 'report_signed', ['number' => $r->getNumber(), 'clientName' => $clientName]);

		if (!empty($input['logTime']) && $hours !== null && $hours > 0) {
			try {
				\OCP\Server::get(TimeService::class)->create($taskId, $userId, [
					'hours' => $hours,
					'date' => $this->fmt($signedAt, 'Y-m-d', $userId),
					'comment' => $this->l10n($userId)->t('Rapport d\'intervention %s', [$r->getNumber()]),
				]);
			} catch (\Throwable $e) {
				$this->logger->info('Rapport ' . $r->getNumber() . ' : temps non enregistré : ' . $e->getMessage());
			}
		}
		if (!empty($input['markDone']) && $task->getStatus() !== 'done') {
			try {
				$this->tasks->update($taskId, $userId, ['status' => 'done']);
			} catch (\Throwable $e) {
				$this->logger->info('Rapport ' . $r->getNumber() . ' : tâche non terminée : ' . $e->getMessage());
			}
		}
		$out = $this->serialize($r);
		if (!empty($input['sendToClient']) && $clientEmail !== '') {
			try {
				$out = $this->send((int)$r->getId(), $userId, $clientEmail);
			} catch (\Throwable $e) {
				$this->logger->warning('Rapport ' . $r->getNumber() . ' non envoyé : ' . $e->getMessage());
				$out['sendError'] = $e->getMessage();
			}
		}
		return $out;
	}

	/**
	 * Envoie (ou renvoie) le PDF par e-mail.
	 */
	public function send(int $id, string $userId, string $email): array {
		$r = $this->get($id);
		$project = $this->permissions->requireRole((int)$r->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		$emails = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $email) ?: []),
			fn ($e) => $e !== '' && $this->mailer->validateMailAddress($e)));
		if ($emails === [] || count($emails) > 10) {
			throw new ValidationException('Adresse e-mail invalide');
		}
		$pdf = $this->pdfContent($r, $userId);
		$l = $this->l10n($userId);
		$sender = $this->principals->getUserDisplayName($userId);
		$t = $this->mailer->createEMailTemplate('gestionprojets.intervention', ['reportId' => $r->getId()]);
		$t->setSubject($l->t('Rapport d\'intervention %1$s — %2$s', [(string)$r->getNumber(), (string)$project->getName()]));
		$t->addHeader();
		$t->addHeading($l->t('Rapport d\'intervention %s', [(string)$r->getNumber()]));
		$t->addBodyText(htmlspecialchars($l->t('Bonjour,')), $l->t('Bonjour,'));
		$body = $l->t('Veuillez trouver ci-joint le rapport de l\'intervention du %1$s (%2$s).',
			[$this->fmt((int)$r->getSignedAt(), 'd/m/Y', (string)$r->getAuthor()), (string)$project->getName()]);
		$t->addBodyText(htmlspecialchars($body), $body);
		$t->addFooter($l->t('Envoyé par %1$s depuis %2$s', [$sender, $this->defaults->getName()]));

		$mail = $this->mailer->createMessage();
		$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $sender . ' (' . $this->defaults->getName() . ')']);
		$replyTo = $this->userManager->get($userId)?->getEMailAddress();
		if ($replyTo) {
			$mail->setReplyTo([$replyTo => $sender]);
		}
		$mail->setTo($emails);
		$mail->useTemplate($t);
		$mail->attach($this->mailer->createAttachment($pdf, $this->fileName($r), 'application/pdf'));
		$failed = $this->mailer->send($mail);
		if (count($failed) === count($emails)) {
			throw new ValidationException('Le message n\'a pas pu être envoyé');
		}
		$r->setSentTo(mb_substr(implode(', ', $emails), 0, 1000));
		$r->setSentAt($this->time->getTime());
		$r = $this->mapper->update($r);
		$this->events->log($project, null, $userId, 'report_sent_client', ['number' => $r->getNumber(), 'count' => count($emails)], false);
		return $this->serialize($r);
	}

	/** Contenu du PDF (fichier rangé avec la tâche, recréé s'il a été supprimé) */
	public function pdfContent(Report $r, string $userId): string {
		$this->permissions->requireRole((int)$r->getProjectId(), $userId);
		if ($r->getPdfAttachmentId()) {
			try {
				return $this->attachments->getFileForDownload((int)$r->getPdfAttachmentId(), $userId)->getContent();
			} catch (\Throwable) {
				// fichier déplacé ou supprimé : recréé ci-dessous
			}
		}
		[$task, $project] = $this->tasks->requireTask((int)$r->getTaskId(), $userId);
		return $this->buildPdf($r, $project, $task, (string)$r->getAuthor());
	}

	public function delete(int $id, string $userId): void {
		$r = $this->get($id);
		$this->permissions->requireRole((int)$r->getProjectId(), $userId, PermissionService::ROLE_MANAGER);
		$this->mapper->delete($r);
	}

	public function get(int $id): Report {
		try {
			return $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Rapport introuvable');
		}
	}

	public function fileName(Report $r): string {
		return FolderService::sanitizeName('Rapport d\'intervention ' . $r->getNumber() . '.pdf');
	}

	public function serialize(Report $r): array {
		$pdf = null;
		if ($r->getPdfAttachmentId()) {
			$pdf = \OCP\Server::get(\OCP\IURLGenerator::class)->linkToRoute('gestionprojets.attachment.download', ['id' => $r->getPdfAttachmentId()]);
		}
		return [
			'id' => (int)$r->getId(),
			'projectId' => (int)$r->getProjectId(),
			'taskId' => (int)$r->getTaskId(),
			'equipmentId' => $r->getEquipmentId() ? (int)$r->getEquipmentId() : null,
			'number' => $r->getNumber(),
			'author' => $r->getAuthor(),
			'authorName' => $this->principals->getUserDisplayName($r->getAuthor()),
			'workDone' => $r->getWorkDone(),
			'parts' => json_decode((string)$r->getParts(), true) ?: [],
			'hours' => $r->getHours(),
			'photosBefore' => json_decode((string)$r->getPhotosBefore(), true) ?: [],
			'photosAfter' => json_decode((string)$r->getPhotosAfter(), true) ?: [],
			'clientName' => $r->getClientName(),
			'clientEmail' => $r->getClientEmail(),
			'clientAbsent' => (bool)$r->getClientAbsent(),
			'signed' => $r->getSignature() !== null && $r->getSignature() !== '',
			'signedAt' => (int)$r->getSignedAt(),
			'pdfUrl' => $pdf,
			'sentTo' => $r->getSentTo(),
			'sentAt' => $r->getSentAt(),
		];
	}

	// ------------------------------------------------------------------ données

	private function nextNumber(Project $project, int $ts): string {
		$prefix = preg_replace('/[^A-Za-z0-9]/', '', (string)$project->getCode()) ?: 'P' . $project->getId();
		$count = count($this->mapper->findBy('project_id', (int)$project->getId()));
		return strtoupper($prefix) . '-RI-' . date('Y', $ts) . '-' . sprintf('%03d', $count + 1);
	}

	/** @return list<array{label: string, qty: string, itemId?: int}> */
	public static function parts(mixed $parts): array {
		$out = [];
		foreach (is_array($parts) ? $parts : [] as $p) {
			$label = mb_substr(trim((string)(is_array($p) ? ($p['label'] ?? '') : $p)), 0, 200);
			if ($label === '') {
				continue;
			}
			$item = ['label' => $label, 'qty' => mb_substr(trim((string)(is_array($p) ? ($p['qty'] ?? '') : '')), 0, 30)];
			// Pièce du stock : déduite à la signature
			if (is_array($p) && !empty($p['itemId'])) {
				$item['itemId'] = (int)$p['itemId'];
			}
			$out[] = $item;
			if (count($out) >= 50) {
				break;
			}
		}
		return $out;
	}

	/** @return list<int> pièces jointes du projet (photos) */
	private function photoIds(Project $project, mixed $ids): array {
		$out = [];
		foreach (is_array($ids) ? $ids : [] as $id) {
			try {
				$a = $this->attachmentMapper->find((int)$id);
			} catch (\Throwable) {
				continue;
			}
			if ((int)$a->getProjectId() === (int)$project->getId() && !in_array((int)$a->getId(), $out, true)) {
				$out[] = (int)$a->getId();
			}
			if (count($out) >= self::MAX_PHOTOS) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Signature dessinée sur le téléphone (data URL PNG ou JPEG) → JPEG sur fond blanc.
	 */
	public static function signatureJpeg(string $dataUrl): ?string {
		if (!preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=\s]+)$#', $dataUrl, $m)) {
			return null;
		}
		$bytes = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
		if ($bytes === false || strlen($bytes) < 100 || strlen($bytes) > 1_500_000) {
			return null;
		}
		$jpeg = SimplePdf::toJpeg($bytes, 800, 85);
		return $jpeg['data'] ?? null;
	}

	private function l10n(string $userId): IL10N {
		$user = $this->userManager->get($userId);
		return $this->l10nFactory->get(Application::APP_ID, $user !== null ? $this->l10nFactory->getUserLanguage($user) : null);
	}

	/** Image d'une pièce jointe convertie en JPEG pour le PDF */
	private function photo(int $attachmentId, string $userId): ?array {
		try {
			$a = $this->attachmentMapper->find($attachmentId);
			if (!str_starts_with((string)$a->getMimetype(), 'image/')) {
				return null;
			}
			$node = $this->folders->getNodeForUser($userId, (int)$a->getFileId())
				?? $this->folders->getNodeForUser((string)$a->getFileOwner(), (int)$a->getFileId());
			if (!$node instanceof File || $node->getSize() > 25_000_000) {
				return null;
			}
			return SimplePdf::toJpeg($node->getContent(), 900, 72);
		} catch (\Throwable) {
			return null;
		}
	}

	// ------------------------------------------------------------------ PDF

	public function buildPdf(Report $r, Project $project, Task $task, string $userId): string {
		$l = $this->l10n($userId);
		$equipment = null;
		if ($r->getEquipmentId()) {
			try {
				/** @var Equipment $equipment */
				$equipment = $this->equipmentMapper->find((int)$r->getEquipmentId());
			} catch (\Throwable) {
				$equipment = null;
			}
		}
		$pdf = new SimplePdf($l->t('Rapport d\'intervention %s', [(string)$r->getNumber()]));
		$m = self::MARGIN;
		$width = SimplePdf::WIDTH - 2 * $m;
		$y = 0.0;
		$page = 0;
		$footer = function () use ($pdf, $r, $l, $m, &$page): void {
			$page++;
			$pdf->line($m, 812, SimplePdf::WIDTH - $m, 812);
			$pdf->text($m, 826, $this->defaults->getName() . ' — ' . $l->t('Rapport d\'intervention %s', [(string)$r->getNumber()]), 8, false, self::GRAY);
			$pdf->textRight(SimplePdf::WIDTH - $m, 826, $l->t('Page %s', [(string)$page]), 8, false, self::GRAY);
		};
		$newPage = function () use ($pdf, $footer, &$y): void {
			$pdf->addPage();
			$footer();
			$y = 50;
		};
		$need = function (float $h) use (&$y, $newPage): void {
			if ($y + $h > 795) {
				$newPage();
			}
		};
		// Titre de section, gardé sur la même page que le début de son contenu ($keep points)
		$section = function (string $title, float $keep = 30) use ($pdf, $need, &$y, $m, $width): void {
			$need(40 + $keep);
			$y += 10;
			$pdf->rect($m, $y, $width, 20, [0.93, 0.95, 0.97]);
			$pdf->text($m + 8, $y + 14, $title, 11, true, self::BLUE);
			$y += 30;
		};
		$paragraph = function (string $text, float $size = 10) use ($pdf, $need, &$y, $m, $width): void {
			foreach (SimplePdf::wrap($text, $width - 16, $size) as $line) {
				$need($size + 4);
				$pdf->text($m + 8, $y + $size, $line, $size);
				$y += $size + 4;
			}
		};

		// En-tête
		$pdf->addPage();
		$footer();
		$pdf->rect(0, 0, SimplePdf::WIDTH, 78, self::BLUE);
		$pdf->text($m, 36, mb_strtoupper($l->t('Rapport d\'intervention')), 18, true, [1, 1, 1]);
		$pdf->text($m, 58, $this->defaults->getName() . ' — ' . (string)$project->getName(), 10, false, [1, 1, 1]);
		$pdf->textRight(SimplePdf::WIDTH - $m, 36, $l->t('N° %s', [(string)$r->getNumber()]), 12, true, [1, 1, 1]);
		$pdf->textRight(SimplePdf::WIDTH - $m, 58, $this->fmt((int)$r->getSignedAt(), 'd/m/Y H:i', (string)$r->getAuthor()), 10, false, [1, 1, 1]);
		$y = 104;

		// Informations
		$rows = [
			[$l->t('Projet'), (string)$project->getName() . ($project->getCode() ? ' (' . $project->getCode() . ')' : '')],
			[$l->t('Intervention'), (string)$task->getTitle()],
		];
		if ($equipment !== null) {
			$rows[] = [$l->t('Équipement'), implode(' · ', array_filter([(string)$equipment->getName(), (string)$equipment->getCode(), (string)$equipment->getLocation()]))];
			if ($equipment->getSerial()) {
				$rows[] = [$l->t('N° de série'), (string)$equipment->getSerial()];
			}
		}
		$rows[] = [$l->t('Intervenant'), $this->principals->getUserDisplayName((string)$r->getAuthor())];
		$rows[] = [$l->t('Date'), $this->fmt((int)$r->getSignedAt(), 'd/m/Y', (string)$r->getAuthor())];
		if ($r->getHours() !== null) {
			$h = (float)$r->getHours();
			$rows[] = [$l->t('Durée'), sprintf('%d h %02d', (int)floor($h), (int)round(($h - floor($h)) * 60))];
		}
		foreach ($rows as [$k, $v]) {
			$lines = SimplePdf::wrap($v, $width - 130, 10);
			$pdf->text($m + 8, $y + 10, $k, 10, true, self::GRAY);
			foreach ($lines as $i => $line) {
				$pdf->text($m + 130, $y + 10 + $i * 14, $line, 10);
			}
			$y += max(1, count($lines)) * 14 + 4;
		}

		$section($l->t('Travaux réalisés'));
		$paragraph((string)$r->getWorkDone());

		$parts = json_decode((string)$r->getParts(), true) ?: [];
		if ($parts !== []) {
			$section($l->t('Pièces et fournitures'));
			$pdf->text($m + 8, $y + 10, $l->t('Désignation'), 9, true, self::GRAY);
			$pdf->textRight($m + $width - 8, $y + 10, $l->t('Quantité'), 9, true, self::GRAY);
			$y += 16;
			foreach ($parts as $p) {
				$lines = SimplePdf::wrap((string)$p['label'], $width - 110, 10);
				$need(count($lines) * 14 + 6);
				$pdf->line($m, $y, $m + $width, $y);
				foreach ($lines as $i => $line) {
					$pdf->text($m + 8, $y + 14 + $i * 14, $line, 10);
				}
				$pdf->textRight($m + $width - 8, $y + 14, (string)$p['qty'], 10);
				$y += count($lines) * 14 + 6;
			}
			$pdf->line($m, $y, $m + $width, $y);
			$y += 4;
		}

		foreach ([[$l->t('Photos avant l\'intervention'), $r->getPhotosBefore()], [$l->t('Photos après l\'intervention'), $r->getPhotosAfter()]] as [$title, $json]) {
			$images = array_values(array_filter(array_map(fn ($id) => $this->photo((int)$id, $userId), json_decode((string)$json, true) ?: [])));
			if ($images === []) {
				continue;
			}
			$cell = ($width - 20) / 3;
			$section($title, $cell * 0.8);
			foreach (array_chunk($images, 3) as $row) {
				$rowHeight = 0.0;
				foreach ($row as $img) {
					$rowHeight = max($rowHeight, min($cell * 0.8, $cell * $img['h'] / max(1, $img['w'])));
				}
				$need($rowHeight + 10);
				foreach ($row as $i => $img) {
					$w = $cell;
					$h = $cell * $img['h'] / max(1, $img['w']);
					if ($h > $rowHeight) {
						$w = $w * $rowHeight / $h;
						$h = $rowHeight;
					}
					$pdf->jpeg($img['data'], $m + $i * ($cell + 10) + ($cell - $w) / 2, $y, $w, $h);
				}
				$y += $rowHeight + 10;
			}
		}

		// Validation
		$section($l->t('Validation'), 130);
		$half = ($width - 20) / 2;
		$pdf->rect($m, $y, $half, 120, null, [0.75, 0.75, 0.75]);
		$pdf->rect($m + $half + 20, $y, $half, 120, null, [0.75, 0.75, 0.75]);
		$pdf->text($m + 8, $y + 16, $l->t('Le client'), 9, true, self::GRAY);
		if ($r->getClientAbsent()) {
			$pdf->text($m + 8, $y + 34, $l->t('Client absent lors de l\'intervention'), 10);
			if ($r->getClientName()) {
				$pdf->text($m + 8, $y + 50, (string)$r->getClientName(), 10);
			}
		} else {
			$pdf->text($m + 8, $y + 32, (string)$r->getClientName(), 10, true);
			$pdf->text($m + 8, $y + 46, $l->t('Signé le %s', [$this->fmt((int)$r->getSignedAt(), 'd/m/Y H:i', (string)$r->getAuthor())]), 8, false, self::GRAY);
			$sig = $r->getSignature() ? base64_decode((string)$r->getSignature(), true) : false;
			if ($sig !== false && $sig !== '') {
				$info = @getimagesizefromstring($sig);
				if ($info !== false) {
					$maxW = $half - 16;
					$maxH = 60.0;
					$scale = min($maxW / max(1, $info[0]), $maxH / max(1, $info[1]));
					$pdf->jpeg($sig, $m + 8, $y + 54, $info[0] * $scale, $info[1] * $scale);
				}
			}
		}
		$pdf->text($m + $half + 28, $y + 16, $l->t('L\'intervenant'), 9, true, self::GRAY);
		$pdf->text($m + $half + 28, $y + 32, $this->principals->getUserDisplayName((string)$r->getAuthor()), 10, true);
		$y += 130;
		return $pdf->output();
	}
}
