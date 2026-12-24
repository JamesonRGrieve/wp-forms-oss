// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it, vi } from 'vitest'

async function page(rows: string): Promise<void> {
	document.body.innerHTML = `<table data-formbuilder-rows="Add a row"><tbody>${rows}</tbody></table>`
	vi.resetModules()
	await import('../admin/rows')
}

describe('a table that takes more rows', () => {
	it('adds an empty one and goes there', async () => {
		await page('<tr><td><input name="formbuilder[1][]" value="Ann"></td></tr>')
		document.querySelector('button')?.click()
		const inputs = [...document.querySelectorAll('input')]

		expect(document.querySelector('button')?.textContent).toBe('Add a row')
		expect(inputs.map(({ name, value }) => [name, value])).toStrictEqual([
			['formbuilder[1][]', 'Ann'],
			['formbuilder[1][]', ''],
		])
		expect(document.activeElement).toBe(inputs[1])
	})

	it('has nothing to add to a table without any', async () => {
		await page('')
		document.querySelector('button')?.click()

		expect(document.querySelectorAll('tr')).toHaveLength(0)
	})
})
