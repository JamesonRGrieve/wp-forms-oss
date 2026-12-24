// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it, vi } from 'vitest'

function write(text: string): void {
	const own = document.querySelector<HTMLInputElement>('[data-formbuilder-other]')
	if (own !== null) {
		own.value = text
		own.dispatchEvent(new Event('input', { bubbles: true }))
	}
}

describe('an answer of their own', () => {
	it('is chosen by writing it, not by emptying the box', async () => {
		document.body.innerHTML = `<input type="radio" name="a" value="Red" checked><input type="radio" name="a" value="" id="other">
			<input type="text" name="a" data-formbuilder-other="other">`
		vi.resetModules()
		await import('../admin/other')
		const other = document.querySelector<HTMLInputElement>('#other')

		write('')
		expect(other?.checked).toBe(false)
		write('Green')
		expect(other?.checked).toBe(true)
	})
})
