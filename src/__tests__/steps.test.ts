// SPDX-License-Identifier: AGPL-3.0-or-later
import { beforeEach, describe, expect, it, vi } from 'vitest'

function element(selector: string): HTMLElement {
	return document.querySelector<HTMLElement>(selector) ?? document.createElement('i')
}

function press(text: string): void {
	for (const button of document.querySelectorAll('button')) {
		if (button.textContent === text) {
			button.click()
		}
	}
}

function open(): string[] {
	return [...document.querySelectorAll<HTMLElement>('[data-formbuilder-field]')]
		.filter((box) => box.style.display !== 'none' && !box.hidden)
		.map((box) => box.dataset.formbuilderField ?? '')
}

function buttons(): string[] {
	return [...document.querySelectorAll('button')].filter((button) => !button.hidden).map((button) => button.textContent)
}

async function page(second = ''): Promise<void> {
	document.body.innerHTML =
		'<form><div data-formbuilder-field="1"><input required value="Ann"></div>' +
		'<div data-formbuilder-field="2" data-formbuilder-page></div>' +
		`<div data-formbuilder-field="3"><input id="third" ${second}></div>` +
		'<div data-formbuilder-field="4" data-formbuilder-page><h3>Last</h3></div><p><button type="submit">Send</button></p></form>'
	element('form').dataset.formbuilderSteps = JSON.stringify({ back: 'Back', next: 'Next', place: 'Step %1$d of %2$d' })
	vi.resetModules()
	await import('../admin/steps')
}

describe('a form in steps', () => {
	beforeEach(async () => {
		await page()
	})

	it('starts with the first and goes to the last and back', () => {
		expect(open()).toStrictEqual(['1'])
		expect(buttons()).toStrictEqual(['Next'])
		expect(element('[role="status"]').textContent).toBe('Step 1 of 3')

		press('Next')

		expect(open()).toStrictEqual(['2', '3'])
		expect(buttons()).toStrictEqual(['Back', 'Next'])
		expect(document.activeElement?.id).toBe('third')

		press('Next')

		expect(open()).toStrictEqual(['4'])
		expect(buttons()).toStrictEqual(['Back', 'Send'])

		press('Back')

		expect(open()).toStrictEqual(['2', '3'])
	})

	it('stays when something is missing', () => {
		document.querySelector('input')?.setAttribute('value', '')
		press('Next')

		expect(open()).toStrictEqual(['1'])
	})

	it('can be saved from any step', () => {
		const later = document.createElement('button')
		later.dataset.formbuilderLater = ''
		const event = new SubmitEvent('submit', { cancelable: true, submitter: later })
		element('form').dispatchEvent(event)

		expect(event.defaultPrevented).toBe(false)
		expect(open()).toStrictEqual(['1'])
	})

	it('leaves out a step that is not shown', () => {
		for (const id of ['2', '3']) {
			element(`[data-formbuilder-field="${id}"]`).hidden = true
		}
		element('form').dispatchEvent(new Event('input'))

		expect(element('[role="status"]').textContent).toBe('Step 1 of 2')

		press('Next')

		expect(open()).toStrictEqual(['4'])
	})

	it('goes on instead of sending from a step before the last', () => {
		const heard = vi.fn()
		element('form').addEventListener('submit', heard)
		const early = new Event('submit', { cancelable: true })
		element('form').dispatchEvent(early)

		expect(early.defaultPrevented).toBe(true)
		expect(heard).not.toHaveBeenCalled()
		expect(open()).toStrictEqual(['2', '3'])

		press('Next')
		element('form').dispatchEvent(new Event('submit', { cancelable: true }))

		expect(heard).toHaveBeenCalledOnce()
	})

	it('opens where something was wrong', async () => {
		await page('aria-invalid="true"')

		expect(open()).toStrictEqual(['2', '3'])
	})
})
