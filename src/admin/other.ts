// SPDX-License-Identifier: AGPL-3.0-or-later
/** Whoever writes an answer of their own means "Other", also after choosing something else. */

document.querySelectorAll<HTMLInputElement>('input[data-formbuilder-other]').forEach((own) => {
	own.addEventListener('input', () => {
		const other = document.getElementById(own.dataset.formbuilderOther ?? '')
		if (other instanceof HTMLInputElement && own.value !== '') {
			other.checked = true
		}
	})
})

export {}
