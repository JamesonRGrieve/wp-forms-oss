// SPDX-License-Identifier: AGPL-3.0-or-later
import { beforeEach, describe, expect, it, vi } from 'vitest'

const none = { rules: [], all: true, hides: false }
const blank = { formula: '', price: 0, ownPrice: false, other: false, product: 0, choices: [], conditions: none }
const sent = {
	currency: 'CAD',
	decimals: 2,
	fields: [
		{ ...blank, id: 1, type: 'number' },
		{ ...blank, id: 2, type: 'number', formula: '{1} * 1.5' },
		{ ...blank, id: 3, type: 'product', formula: '100 / {1}' },
		{ ...blank, id: 4, type: 'text', conditions: { ...none, rules: [{ field: 1, operator: '>', value: '3' }] } },
	],
}

function text(selector: string): string {
	return document.querySelector(selector)?.textContent ?? 'missing'
}

function fill(value: string): void {
	const input = document.querySelector('input')
	if (input !== null) {
		input.value = value
		input.dispatchEvent(new Event('input', { bubbles: true }))
	}
}

describe('a form that is being filled in', () => {
	beforeEach(async () => {
		document.body.innerHTML =
			'<form><div data-formbuilder-field="1"><input name="formbuilder[1][]" value="2"></div>' +
			'<div data-formbuilder-field="2"><p hidden><output data-formbuilder-result="2"></output></p></div>' +
			'<div data-formbuilder-field="4"><input name="formbuilder[4][]"></div>' +
			'<p hidden><output data-formbuilder-result="total"></output></p></form><form id="other"></form>'
		document.querySelector('form')?.setAttribute('data-formbuilder', JSON.stringify(sent))
		vi.resetModules()
		await import('../admin/forms')
	})

	it('starts with what is already there', () => {
		expect(text('[data-formbuilder-result="2"]')).toBe('3')
		expect(text('[data-formbuilder-result="total"]')).toBe('50.00 CAD')
		expect(document.querySelectorAll('p[hidden]')).toHaveLength(0)
		expect(document.querySelector('[data-formbuilder-field="4"]')?.hasAttribute('hidden')).toBe(true)
	})

	it('follows every change', () => {
		fill('8')

		expect(text('[data-formbuilder-result="total"]')).toBe('12.50 CAD')
		expect(document.querySelector('[data-formbuilder-field="4"]')?.hasAttribute('hidden')).toBe(false)

		fill('0')

		expect(text('[data-formbuilder-result="total"]')).toBe('— CAD')
	})
})
