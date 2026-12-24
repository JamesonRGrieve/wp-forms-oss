// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it } from 'vitest'
import examples from '../../tests/fixtures/forms.json'
import { Answers, type Field, type Rule } from '../calculation/answers'

/** As it is stored: the server fills in what isn't there before a browser gets it. */
interface Stored {
	id: number
	type: string
	formula?: string | undefined
	price?: number | undefined
	own_price?: boolean | undefined
	other?: boolean | undefined
	product?: number | undefined
	choices?: { text: string; value?: string | undefined; price: number }[] | undefined
	conditions?: { rules: Rule[]; match?: string | undefined; action?: string | undefined } | undefined
}

interface Example {
	name: string
	fields: Stored[]
	answers: Record<string, string[] | undefined>
	shown: number[]
	total: number | null
}

const forms: Example[] = examples

function field({
	id,
	type,
	formula = '',
	price = 0,
	own_price: ownPrice = false,
	product = 0,
	other = false,
	...more
}: Stored): Field {
	const choices = (more.choices ?? []).map((choice) => ({ value: choice.value ?? choice.text, price: choice.price }))
	const { rules = [], match, action } = more.conditions ?? {}

	return {
		id,
		type,
		formula,
		price,
		ownPrice,
		other,
		product,
		choices,
		conditions: { rules, all: match !== 'any', hides: action === 'hide' },
	}
}

describe('the browser agrees with the server', () => {
	it.each(forms)('about $name', ({ fields, answers, shown, total }) => {
		const read = new Answers(fields.map(field), (id) => answers[id] ?? [], 2)

		expect(fields.map(({ id }) => id).filter((id) => read.shows(id))).toStrictEqual(shown)
		expect(read.total()).toBe(total ?? NaN)
	})

	it('about a field that is not there', () => {
		const read = new Answers([], () => [], 2)

		expect(read.shows(1)).toBe(false)
		expect(read.calculated(1)).toBeNaN()
	})
})
