<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Impersonate\AuditLog;

use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Admin audit log operations of the Impersonate app.
 */
enum Operation: string {
	case UserImpersonated = 'impersonate.user.impersonated';
	case ImpersonationEnded = 'impersonate.user.impersonation_ended';
	case ImpersonationDenied = 'impersonate.user.impersonation_denied';

	/**
	 * Builds the audit event. Null parameters are logged as empty strings, as admin_audit drops entries with null parameters.
	 *
	 * @param array<string, string|int|null> $parameters named scalar parameters
	 */
	public function event(string $message, array $parameters = []): CriticalActionPerformedEvent {
		$parameters = array_map(static fn (string|int|null $value): string|int => $value ?? '', $parameters);
		return new CriticalActionPerformedEvent($message, $parameters, false, $this->value);
	}
}
