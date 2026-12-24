// SPDX-License-Identifier: AGPL-3.0-or-later
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const render = vi.fn<NonNullable<Window['turnstile']>['render']>()
const requestSubmit = vi.fn()
let scripts: HTMLScriptElement[] = []

function form(): HTMLFormElement {
	return document.querySelector('form') ?? document.createElement('form')
}

function send(): Event {
	const event = new SubmitEvent('submit', {
		bubbles: true,
		cancelable: true,
		submitter: document.querySelector('button'),
	})
	form().dispatchEvent(event)

	return event
}

async function arrive(kind: 'load' | 'error'): Promise<void> {
	scripts[0]?.dispatchEvent(new Event(kind))
	await vi.advanceTimersByTimeAsync(0)
}

describe('the check that a visitor is a person', () => {
	beforeEach(async () => {
		vi.useFakeTimers()
		vi.resetModules()
		render.mockReset()
		requestSubmit.mockReset()
		scripts = []
		vi.spyOn(document.head, 'append').mockImplementation((...added: (Node | string)[]) => {
			scripts.push(...added.filter((node) => node instanceof HTMLScriptElement))
		})
		window.turnstile = { render }
		document.body.innerHTML = '<form><input><div data-formbuilder-human="key"></div><button>Send</button></form>'
		form().requestSubmit = requestSubmit
		await import('../admin/human')
	})

	afterEach(() => {
		vi.useRealTimers()
		vi.restoreAllMocks()
	})

	it('loads nothing until somebody touches the form, and then once', async () => {
		expect(scripts).toHaveLength(0)

		form().dispatchEvent(new Event('focusin'))
		form().dispatchEvent(new Event('pointerdown'))
		await arrive('load')

		expect(scripts).toHaveLength(1)
		expect(render).toHaveBeenCalledOnce()
		expect(render.mock.calls[0]?.[1].sitekey).toBe('key')
	})

	it('holds a form that is sent at once until the check is done', async () => {
		expect(send().defaultPrevented).toBe(true)
		expect(send().defaultPrevented).toBe(true)

		await arrive('load')

		expect(requestSubmit).not.toHaveBeenCalled()

		render.mock.calls[0]?.[1].callback()
		await vi.advanceTimersByTimeAsync(0)

		expect(requestSubmit).toHaveBeenCalledExactlyOnceWith(document.querySelector('button'))
		expect(send().defaultPrevented).toBe(false)
	})

	it('waits no longer than fifteen seconds', async () => {
		send()
		await arrive('load')
		await vi.advanceTimersByTimeAsync(14_000)

		expect(requestSubmit).not.toHaveBeenCalled()

		await vi.advanceTimersByTimeAsync(1_000)

		expect(requestSubmit).toHaveBeenCalledOnce()
	})

	it('lets the server answer when Cloudflare is blocked', async () => {
		delete window.turnstile
		send()
		await arrive('error')

		expect(requestSubmit).toHaveBeenCalledOnce()
	})
})
