<?php

/**
 * SPDX-FileCopyrightText: 2017-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2015-2017 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Impersonate\Controller;

use OCA\Impersonate\AuditLog\Operation;
use OCA\Impersonate\Events\BeginImpersonateEvent;
use OCA\Impersonate\Service\ConfigService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class SettingsController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		protected IUserManager $userManager,
		protected IGroupManager $groupManager,
		protected IUserSession $userSession,
		protected ISession $session,
		protected IAppConfig $config,
		protected LoggerInterface $logger,
		protected IL10N $l,
		protected IEventDispatcher $eventDispatcher,
		protected IAppManager $appManager,
		protected ConfigService $configService,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * @UseSession
	 * @NoAdminRequired
	 * @throws AppConfigTypeConflictException
	 */
	public function impersonate(string $userId): JSONResponse {
		/** @var IUser $impersonator */
		$impersonator = $this->userSession->getUser();

		$this->logger->warning(
			sprintf(
				'User %s trying to impersonate user %s',
				$impersonator->getUID(),
				$userId
			),
			[
				'app' => 'impersonate',
			]
		);

		$impersonatee = $this->userManager->get($userId);
		if ($impersonatee === null) {
			return $this->deny($impersonator, $userId, 'user_not_found', $this->l->t('User not found'), Http::STATUS_NOT_FOUND);
		}

		if (!$this->groupManager->isAdmin($impersonator->getUID())
			&& !$this->groupManager->isDelegatedAdmin($impersonator->getUID())
			&& !$this->groupManager->getSubAdmin()->isUserAccessible($impersonator, $impersonatee)) {
			return $this->deny($impersonator, $userId, 'not_user_admin', $this->l->t('Insufficient permissions to impersonate user'));
		}

		$authorized = json_decode($this->config->getValueString('impersonate', 'authorized', '["admin"]'));
		if (!empty($authorized)) {
			$userGroups = $this->groupManager->getUserGroupIds($impersonator);

			if (!array_intersect($userGroups, $authorized)) {
				return $this->deny($impersonator, $userId, 'not_in_authorized_group', $this->l->t('Insufficient permissions to impersonate user'));
			}
		}

		$protected = json_decode($this->config->getValueString('impersonate', 'protected', '[]'));
		if (!empty($protected)) {
			$impersonateeGroups = $this->groupManager->getUserGroupIds($impersonatee);

			if (array_intersect($impersonateeGroups, $protected)) {
				return $this->deny($impersonator, $userId, 'protected_user', $this->l->t('This user cannot be impersonated'));
			}
		}

		if ($impersonatee->getLastLogin() === 0) {
			return $this->deny($impersonator, $userId, 'never_logged_in', $this->l->t('Cannot impersonate the user because it was never logged in'));
		}

		if ($impersonatee->getUID() === $impersonator->getUID()) {
			return $this->deny($impersonator, $userId, 'self_impersonation', $this->l->t('Cannot impersonate yourself'));
		}

		$config = $this->configService->getUserNotificationSetting($this->groupManager->isAdmin($impersonatee->getUID()));
		if (($config & ConfigService::NOTIFICATION_ACTIVITY) && !$this->appManager->isEnabledForUser('activity', $impersonatee->getUID())
			|| ($config & ConfigService::NOTIFICATION_PUSH) && !$this->appManager->isEnabledForUser('notifications', $impersonatee->getUID())) {
			return $this->deny($impersonator, $userId, 'notification_app_disabled', $this->l->t('Impersonation cannot proceed if any application specified in the impersonation notifications setting (e.g., \'impersonate.notifications\') is not active.'));
		}

		$this->logger->warning(
			sprintf(
				'Changing to user %s',
				$userId
			),
			[
				'app' => 'impersonate',
			]
		);
		if ($this->session->get('oldUserId') === null) {
			$this->session->set('oldUserId', $impersonator->getUID());
		}

		$this->eventDispatcher->dispatchTyped(new BeginImpersonateEvent($impersonator, $impersonatee));

		$this->userSession->setUser($impersonatee);
		$this->eventDispatcher->dispatchTyped(Operation::UserImpersonated->event(
			'User %s impersonated user %s',
			['impersonatorUid' => $impersonator->getUID(), 'impersonatedUid' => $impersonatee->getUID()],
		));
		return new JSONResponse();
	}

	/**
	 * Logs the denied impersonation attempt and returns the error response.
	 */
	private function deny(IUser $impersonator, string $impersonatedUid, string $reason, string $message, int $status = Http::STATUS_FORBIDDEN): JSONResponse {
		$this->eventDispatcher->dispatchTyped(Operation::ImpersonationDenied->event(
			'User %s was denied impersonating user %s: %s',
			['impersonatorUid' => $impersonator->getUID(), 'impersonatedUid' => $impersonatedUid, 'reason' => $reason],
		));
		return new JSONResponse(['message' => $message], $status);
	}
}
