// SPDX-License-Identifier: AGPL-3.0-or-later
/**
 * Cloudflare Turnstile, loaded only when somebody touches a form: it is far heavier than the page around it. A form
 * that is sent before the check is done, by autofill for example, waits for it.
 */

interface Turnstile {
	render: (box: HTMLElement, options: { sitekey: string; callback: () => void }) => string
}

declare global {
	interface Window {
		turnstile?: Turnstile
	}
}

const patience = 15_000
let loading: Promise<void> | undefined

async function load(): Promise<void> {
	loading ??= new Promise((resolve) => {
		const script = document.createElement('script')
		const done = (): void => {
			resolve()
		}
		script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
		script.addEventListener('load', done)
		script.addEventListener('error', done)
		document.head.append(script)
	})

	return loading
}

async function pass(box: HTMLElement): Promise<void> {
	await load()

	return new Promise((resolve) => {
		if (window.turnstile === undefined) {
			resolve() // blocked: the server says what is wrong
		}
		window.turnstile?.render(box, { sitekey: box.dataset.formbuilderHuman ?? '', callback: resolve })
	})
}

async function late(): Promise<void> {
	return new Promise((resolve) => {
		setTimeout(resolve, patience)
	})
}

function guard(box: HTMLElement): void {
	const form = box.closest('form')
	let checking: Promise<void> | undefined
	let ready = false
	let waiting = false
	const check = async (): Promise<void> => {
		checking ??= pass(box)
		await checking
		ready = true
	}
	const start = (): void => {
		void check()
	}
	form?.addEventListener('focusin', start)
	form?.addEventListener('pointerdown', start)
	form?.addEventListener('submit', (event) => {
		if (ready) {
			return
		}
		event.preventDefault()
		if (waiting) {
			return
		}
		waiting = true
		const { submitter } = event
		const send = async (): Promise<void> => {
			await Promise.race([check(), late()])
			ready = true
			form.requestSubmit(submitter)
		}
		void send()
	})
}

document.querySelectorAll<HTMLElement>('[data-formbuilder-human]').forEach(guard)

export {}
