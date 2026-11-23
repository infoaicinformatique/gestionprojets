<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ContactService;
use OCA\GestionProjets\Service\ReportService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Contacts (parties prenantes) et rapport d'avancement par e-mail.
 */
class ContactController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ContactService $contacts,
		private ReportService $reports,
		private \OCA\GestionProjets\Service\MailAccountService $mailAccounts,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function search(string $search = ''): JSONResponse {
		return $this->handle(function () use ($search) {
			$this->uid();
			return $this->contacts->search($search);
		});
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->contacts->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->contacts->add($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $stakeholderId): JSONResponse {
		return $this->handle(fn () => $this->contacts->update($stakeholderId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $stakeholderId): JSONResponse {
		return $this->handle(function () use ($stakeholderId) {
			$this->contacts->delete($stakeholderId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function reportRecipients(int $id): JSONResponse {
		return $this->handle(fn () => $this->reports->recipients($id, $this->uid()));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 600)]
	public function sendReport(int $id, array $emails = [], string $message = '', string $accountId = ''): JSONResponse {
		return $this->handle(fn () => $this->reports->send($id, $this->uid(), $emails, $message, $accountId));
	}

	/**
	 * Comptes de l'application Mail utilisables pour envoyer (API Mail Provider).
	 */
	#[NoAdminRequired]
	public function mailAccounts(): JSONResponse {
		return $this->handle(fn () => $this->mailAccounts->accounts($this->uid()));
	}
}
