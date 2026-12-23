/**
 * SPDX-FileCopyrightText: 2017-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2017 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCurrentUser } from '@nextcloud/auth'
import { showMessage, showWarning, TOAST_PERMANENT_TIMEOUT } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

// eslint-disable-next-line  @typescript-eslint/no-explicit-any
declare const OC: any

(function(OC): void {
	/**
	 *
	 */
	function logoutHandler(): void {
		const xhr = new XMLHttpRequest()
		xhr.onreadystatechange = function(): void {
			if (xhr.readyState === XMLHttpRequest.DONE) {
				if (xhr.status === 0 || (xhr.status >= 200 && xhr.status < 400)) {
					window.location = generateUrl('settings/users')
				} else {
					showWarning(t('impersonate', 'Could not log out, please try again'))
				}
			}
		}
		xhr.open('POST', generateUrl('apps/impersonate/logout'))
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded')
		xhr.send('requesttoken=' + encodeURIComponent(OC.requestToken))
	}
	// Delegated in the capture phase: the account menu may render #logout after this
	// script runs, and preventDefault() must come before its own click handler
	document.addEventListener('click', (event: MouseEvent): void => {
		if (event.target instanceof Element && event.target.closest('#logout')) {
			event.preventDefault()
			logoutHandler()
		}
	}, true)

	document.addEventListener('DOMContentLoaded', (): void => {
		const text = '<a href="' + generateUrl('apps/files') + '">'
			+ t('impersonate', 'Logged in as {name} ({uid})', { uid: getCurrentUser()?.uid, name: getCurrentUser()?.displayName })
			+ '</a>'

		showMessage(text, { isHTML: true, timeout: TOAST_PERMANENT_TIMEOUT })
	})
})(OC)
