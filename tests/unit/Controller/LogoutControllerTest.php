<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Impersonate\Tests\Controller;

use OCA\Impersonate\AuditLog\Operation;
use OCA\Impersonate\Controller\LogoutController;
use OCA\Impersonate\Events\EndImpersonateEvent;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class LogoutControllerTest extends TestCase {
	private IUserManager&MockObject $userManager;
	private IUserSession&MockObject $userSession;
	private ISession&MockObject $session;
	private IEventDispatcher&MockObject $eventDispatcher;
	private LogoutController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->userManager = $this->createMock(IUserManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->session = $this->createMock(ISession::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->controller = new LogoutController(
			'impersonate',
			$this->createMock(IRequest::class),
			$this->userManager,
			$this->userSession,
			$this->session,
			$this->createMock(LoggerInterface::class),
			$this->eventDispatcher,
		);
	}

	public function testLogoutLogsEndOfImpersonation(): void {
		$impersonator = $this->createMock(IUser::class);
		$impersonator->method('getUID')->willReturn('admin');
		$impersonated = $this->createMock(IUser::class);
		$impersonated->method('getUID')->willReturn('alice');

		$this->session->method('get')->with('oldUserId')->willReturn('admin');
		$this->userManager->method('get')->with('admin')->willReturn($impersonator);
		$this->userSession->method('getUser')->willReturn($impersonated);
		$this->userSession->expects($this->once())->method('setUser')->with($impersonator);

		$events = [];
		$this->eventDispatcher->expects($this->exactly(2))
			->method('dispatchTyped')
			->willReturnCallback(function (object $event) use (&$events): void {
				$events[] = $event;
			});

		$this->assertEquals(new JSONResponse(), $this->controller->logout());

		$this->assertInstanceOf(EndImpersonateEvent::class, $events[0]);
		$audit = $events[1];
		$this->assertInstanceOf(CriticalActionPerformedEvent::class, $audit);
		$this->assertSame(Operation::ImpersonationEnded->value, $audit->getOperation());
		$this->assertSame('User %s stopped impersonating user %s', $audit->getLogMessage());
		$this->assertSame(['impersonatorUid' => 'admin', 'impersonatedUid' => 'alice'], $audit->getParameters());
	}

	public function testLogoutWithoutImpersonatorLogsNothing(): void {
		$this->session->method('get')->with('oldUserId')->willReturn(null);
		$this->userManager->method('get')->willReturn(null);

		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->logout()->getStatus());
	}
}
