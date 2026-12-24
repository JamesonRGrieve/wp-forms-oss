// SPDX-License-Identifier: AGPL-3.0-or-later
/** Shows a form with pages one step at a time. Which fields a step shows is up to forms.ts. */

interface Words {
	back: string
	next: string
	place: string
}

type Control = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement

function split(form: HTMLFormElement): HTMLElement[][] {
	const steps: HTMLElement[][] = []
	for (const box of form.querySelectorAll<HTMLElement>('[data-formbuilder-field]')) {
		const step = steps.at(-1)
		if (step === undefined || box.dataset.formbuilderPage !== undefined) {
			steps.push([box])
		} else {
			step.push(box)
		}
	}

	return steps
}

function button(text: string, press: () => void): HTMLButtonElement {
	const made = document.createElement('button')
	made.type = 'button'
	made.className = 'wp-element-button'
	made.textContent = text
	made.addEventListener('click', press)

	return made
}

function shown(step: HTMLElement[]): boolean {
	return step.some((box) => !box.hidden)
}

function controls(step: HTMLElement[]): Control[] {
	return step
		.filter((box) => !box.hidden)
		.flatMap((box) => [...box.querySelectorAll<Control>('input, select, textarea')])
}

function walk(form: HTMLFormElement): void {
	const words = JSON.parse(form.dataset.formbuilderSteps ?? '') as Words
	const steps = split(form)
	const send = form.querySelector<HTMLButtonElement>('button[type="submit"]')
	const wrong = steps.findIndex((step) => step.some((box) => box.querySelector('[aria-invalid]') !== null))
	let at = Math.max(0, wrong === -1 ? steps.findIndex(shown) : wrong)

	const beside = (way: 1 | -1): number => {
		let found = at + way
		while (steps[found] !== undefined && !shown(steps[found] ?? [])) {
			found += way
		}

		return found
	}
	const place = document.createElement('p')
	place.setAttribute('role', 'status')
	const show = (): void => {
		steps.forEach((step, index) => {
			for (const box of step) {
				box.style.display = index === at ? '' : 'none'
			}
		})
		const open = steps.filter(shown)
		const number = open.indexOf(steps[at] ?? []) + 1
		place.textContent = words.place.replace('%1$d', String(number)).replace('%2$d', String(open.length))
		const last = steps[beside(1)] === undefined
		back.hidden = steps[beside(-1)] === undefined
		next.hidden = last
		if (send !== null) {
			send.hidden = !last
		}
	}
	const go = (way: 1 | -1): void => {
		// The browser says what is missing, in the visitor's own language.
		if (way === 1 && !controls(steps[at] ?? []).every((control) => control.reportValidity())) {
			return
		}
		at = beside(way)
		show()
		controls(steps[at] ?? [])[0]?.focus()
	}
	const back = button(words.back, () => {
		go(-1)
	})
	const next = button(words.next, () => {
		go(1)
	})
	form.prepend(place)
	send?.before(back, ' ', next, ' ')
	form.addEventListener('input', show)
	// Enter in a field sends the form, also from the first step. Before anything else hears of it.
	form.addEventListener(
		'submit',
		(event) => {
			// Whoever goes on later needn't have finished.
			const later = event.submitter?.hasAttribute('data-formbuilder-later') ?? false
			if (!later && steps[beside(1)] !== undefined) {
				event.preventDefault()
				event.stopImmediatePropagation()
				go(1)
			}
		},
		{ capture: true },
	)
	show()
}

document.querySelectorAll<HTMLFormElement>('form[data-formbuilder-steps]').forEach(walk)

export {}
