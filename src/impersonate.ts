/**
 * SPDX-FileCopyrightText: 2017-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2017 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showConfirmation, showWarning } from '@nextcloud/dialogs'
import { subscribe } from '@nextcloud/event-bus'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

// eslint-disable-next-line  @typescript-eslint/no-explicit-any
declare const OC: any
// eslint-disable-next-line  @typescript-eslint/no-explicit-any
declare const OCA: any

interface User {
	id: string
	groups: string[]
}

(function(OC) {
	const protectedGroups = loadState<string[]>('impersonate', 'protected', [])

	/**
	 *
	 * @param userId of the targeted user
	 */
	function impersonate(userId: string): void {
		const xhr = new XMLHttpRequest()
		xhr.onreadystatechange = function(): void {
			if (xhr.readyState === XMLHttpRequest.DONE) {
				if (xhr.status === 0 || (xhr.status >= 200 && xhr.status < 300)) {
					window.location = generateUrl('/')
				} else {
					showWarning(xhr.response?.message ?? t('impersonate', 'Could not impersonate user'))
				}
			}
		}
		xhr.open('POST', generateUrl('apps/impersonate/user'))
		xhr.responseType = 'json'
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded')
		xhr.send('userId=' + encodeURIComponent(userId) + '&requesttoken=' + encodeURIComponent(OC.requestToken))
	}

	/**
	 *
	 * @param event (unused)
	 * @param user user object of the targeted account
	 */
	async function impersonateDialog(event: Event, user: User): void {
		const confirmed = await showConfirmation({
			name: t('impersonate', 'Impersonate user'),
			text: t('impersonate', 'Are you sure you want to impersonate "{userId}"?', { userId: user.id }),
		})
		if (confirmed) {
			impersonate(user.id)
		}
	}

	/**
	 *
	 * @param user user object of the targeted account
	 */
	function isImpersonable(user: User): boolean {
		return !user.groups.some((group) => protectedGroups.includes(group))
	}

	/**
	 * Add the action to the account management
	 */
	function registerAction(): void {
		OCA.Settings.UserList.registerAction('icon-user', t('impersonate', 'Impersonate'), impersonateDialog, isImpersonable)
	}

	subscribe('settings:user-management:loaded', registerAction)
	// The account management may have been loaded before this script
	if (OCA.Settings?.UserList?.registerAction) {
		registerAction()
	}
})(OC)
