// SPDX-License-Identifier: AGPL-3.0-or-later
import { beforeEach, describe, expect, it, vi } from 'vitest'

const item = (id: string): string =>
	`<div id="f${id}"><details><summary>Field ${id}</summary><input name="formbuilder_form[fields][${id}][place]" value="${id}"></details></div>`

const order = (): string[] => [...document.querySelectorAll('[data-formbuilder-fields] > div')].map(({ id }) => id)
const places = (): string[] => [...document.querySelectorAll('input')].map(({ value }) => value)
const press = (id: string, label: string): void =>
	document.querySelector<HTMLElement>(`#f${id} [aria-label^="${label}"]`)?.click()

function drag(id: string, kind: string, target = 'span'): Event {
	const event = new Event(kind, { bubbles: true, cancelable: true })
	document.querySelector(`#f${id} ${target}`)?.dispatchEvent(event)
	return event
}

describe('the fields in the editor', () => {
	beforeEach(async () => {
		document.body.innerHTML = `<div data-formbuilder-fields data-up="Move up" data-down="Move down">${item('1')}${item('2')}${item('3')}</div>
			<p data-formbuilder-more="Add another"><select name="formbuilder_form[add][]"><option value="">—</option><option value="text">Text</option></select></p>`
		vi.resetModules()
		await import('../admin/editor')
	})

	it('move with buttons and keep the focus', () => {
		press('3', 'Move up')

		expect(order()).toStrictEqual(['f1', 'f3', 'f2'])
		expect(places()).toStrictEqual(['1', '2', '3'])
		expect(document.activeElement?.getAttribute('aria-label')).toBe('Move up: Field 3')

		press('1', 'Move down')
		expect(order()).toStrictEqual(['f3', 'f1', 'f2'])
	})

	it('stay where they are at the ends', () => {
		press('1', 'Move up')
		press('3', 'Move down')

		expect(order()).toStrictEqual(['f1', 'f2', 'f3'])
	})

	it('can be dragged both ways by their handle', () => {
		drag('1', 'dragstart')
		expect(drag('1', 'dragover', 'summary').defaultPrevented).toBe(true)
		drag('3', 'dragover', 'summary')
		expect(order()).toStrictEqual(['f2', 'f3', 'f1'])
		drag('2', 'dragover', 'summary')
		expect(order()).toStrictEqual(['f1', 'f2', 'f3'])

		drag('1', 'dragend')
		expect(drag('3', 'dragover', 'summary').defaultPrevented).toBe(false)
		expect(order()).toStrictEqual(['f1', 'f2', 'f3'])
	})

	it('can be added several at a time', () => {
		const more = document.querySelector<HTMLElement>('body > button')
		more?.click()
		more?.click()
		const selects = [...document.querySelectorAll('select')]

		expect(more?.textContent).toBe('Add another')
		expect(selects.map(({ name }) => name)).toStrictEqual(Array.from({ length: 3 }, () => 'formbuilder_form[add][]'))
		expect(document.activeElement).toBe(selects[2])
	})
})
