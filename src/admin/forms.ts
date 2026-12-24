// SPDX-License-Identifier: AGPL-3.0-or-later
/** Shows and hides fields and keeps the amounts current while a visitor fills in a form. */
import { Answers, type Field } from '../calculation/answers'

interface Sent {
	fields: Field[]
	currency: string
	decimals: number
}

function follow(form: HTMLFormElement): void {
	const { fields, currency, decimals } = JSON.parse(form.dataset.formbuilder ?? '') as Sent
	const update = (): void => {
		const filled = new FormData(form)
		const given = (id: number): string[] =>
			['formbuilder', 'formbuilder_files']
				.flatMap((name) => filled.getAll(`${name}[${String(id)}][]`))
				.map((answer) => (typeof answer === 'string' ? answer : answer.name))
		const answers = new Answers(fields, given, decimals)
		for (const box of form.querySelectorAll<HTMLElement>('[data-formbuilder-field]')) {
			box.hidden = !answers.shows(Number(box.dataset.formbuilderField))
		}
		for (const output of form.querySelectorAll<HTMLElement>('[data-formbuilder-result]')) {
			const { formbuilderResult: wanted } = output.dataset
			const [amount, digits, unit] =
				wanted === 'total'
					? [answers.amount(answers.total()), decimals, ` ${currency}`]
					: [answers.calculated(Number(wanted)), 0, '']
			const written = new Intl.NumberFormat(undefined, {
				minimumFractionDigits: digits,
				maximumFractionDigits: Math.max(digits, 6),
			})
			output.textContent = `${Number.isNaN(amount) ? '—' : written.format(amount)}${unit}`
			output.closest('p')?.removeAttribute('hidden')
		}
	}
	form.addEventListener('input', update)
	// Going back to the page brings the answers back, but tells nobody.
	window.addEventListener('pageshow', update)
	update()
}

document.querySelectorAll<HTMLFormElement>('form[data-formbuilder]').forEach(follow)
