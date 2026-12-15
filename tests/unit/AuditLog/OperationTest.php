<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Impersonate\Tests\AuditLog;

use OCA\Impersonate\AuditLog\Operation;
use Test\TestCase;

class OperationTest extends TestCase {
	public function testOperationIdsMatchFormat(): void {
		foreach (Operation::cases() as $operation) {
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
		}
	}

	public function testEventCarriesMessageParametersAndOperation(): void {
		$event = Operation::UserImpersonated->event('User %s impersonated user %s', ['impersonatorUid' => 'admin', 'impersonatedUid' => 'alice']);

		$this->assertSame('User %s impersonated user %s', $event->getLogMessage());
		$this->assertSame(['impersonatorUid' => 'admin', 'impersonatedUid' => 'alice'], $event->getParameters());
		$this->assertSame('impersonate.user.impersonated', $event->getOperation());
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::ImpersonationEnded->event('User %s stopped impersonating user %s', ['impersonatorUid' => 'admin', 'impersonatedUid' => null]);

		$this->assertSame(['impersonatorUid' => 'admin', 'impersonatedUid' => ''], $event->getParameters());
	}
}
