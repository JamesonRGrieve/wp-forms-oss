// SPDX-License-Identifier: AGPL-3.0-or-later
/** The same as Conditions.php, Visibility.php and Order.php. The server works it all out again and decides. */
import { result } from './formula'

export interface Rule {
	field: number
	operator: string
	value: string
}

interface Choice {
	value: string
	price: number
}

/** A field as Markup.php prints it. */
export interface Field {
	id: number
	type: string
	formula: string
	price: number
	ownPrice: boolean
	other: boolean
	product: number
	choices: Choice[]
	conditions: { rules: Rule[]; all: boolean; hides: boolean }
}

const amount = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i

function compares(operator: string, answer: string, value: string): boolean {
	const numbers = amount.test(answer) && amount.test(value)
	switch (operator) {
		case 'is':
			return numbers ? Number(answer) === Number(value) : answer === value
		case '>':
			return numbers && Number(answer) > Number(value)
		case '<':
			return numbers && Number(answer) < Number(value)
		case 'contains':
			return value !== '' && answer.includes(value)
		case 'starts_with':
			return value !== '' && answer.startsWith(value)
		default:
			return value !== '' && answer.endsWith(value)
	}
}

function holds({ operator, value }: Rule, answers: string[]): boolean {
	const given = answers.length === 0 ? [''] : answers
	const wanted = value.trim().toLowerCase()
	const any = (how: string): boolean => given.some((answer) => compares(how, answer.trim().toLowerCase(), wanted))

	return operator === 'isnot' ? !any('is') : any(operator)
}

function add(numbers: number[]): number {
	return numbers.reduce((total, next) => total + next, 0)
}

export class Answers {
	private readonly known = new Map<number, boolean>()
	private readonly busy = new Set<number>()

	constructor(
		private readonly fields: readonly Field[],
		private readonly given: (field: number) => string[],
		private readonly decimals: number,
	) {}

	shows(id: number): boolean {
		const field = this.field(id)
		if (field === undefined) {
			return false
		}
		const known = this.known.get(id)
		if (known !== undefined) {
			return known
		}
		this.known.set(id, true) // two fields that wait for each other are both shown
		const shown = this.meets(field) && this.around(field).every((outer) => this.shows(outer.id))
		this.known.set(id, shown)

		return shown
	}

	/** In the smallest unit of the currency; NaN when it can't be worked out. */
	total(): number {
		const products = this.fields.filter(
			(field) => field.type === 'product' && this.shows(field.id) && this.wanted(field),
		)
		const lines = products.map((field) => {
			const quantity = this.quantity(field.id)

			return quantity > 0 ? this.smallest(this.amount(this.price(field)) * quantity) : 0
		})

		return Math.max(0, add(lines))
	}

	/** The result of a calculated field; NaN when it can't be worked out. */
	calculated(id: number): number {
		const field = this.field(id)
		if (field === undefined || this.busy.has(id)) {
			return NaN
		}
		this.busy.add(id)
		const found = result(field.formula, (other, part) => this.value(Math.trunc(Number(other)), part))
		this.busy.delete(id)

		return found
	}

	amount(units: number): number {
		return units / 10 ** this.decimals
	}

	private field(id: number): Field | undefined {
		return this.fields.find((field) => field.id === id)
	}

	private answers(id: number): string[] {
		if (!this.shows(id)) {
			return []
		}
		const field = this.field(id)
		if (field === undefined || field.formula === '') {
			const given = this.given(id)
			return field?.other === true ? given.filter((answer) => answer.trim() !== '').slice(0, 1) : given
		}
		const found = this.calculated(id)

		return Number.isNaN(found) ? [] : [String(Number(found.toFixed(6)))]
	}

	private meets({ conditions: { rules, all, hides } }: Field): boolean {
		const held = (rule: Rule): boolean => holds(rule, this.answers(rule.field))

		return rules.length === 0 || (all ? rules.every(held) : rules.some(held)) !== hides
	}

	/** The page and the section it stands in. */
	private around(field: Field): Field[] {
		const before = this.fields.slice(0, this.fields.indexOf(field))
		const types = before.map(({ type }) => type)
		const page = field.type === 'page' ? -1 : types.lastIndexOf('page')
		const section = field.type === 'page' || field.type === 'section' ? -1 : types.lastIndexOf('section')

		return before.filter((outer) => outer === before[page] || (section > page && outer === before[section]))
	}

	private wanted(field: Field): boolean {
		return field.formula !== '' || (field.choices.length === 0 && !field.ownPrice) || this.answers(field.id).length > 0
	}

	private quantity(product: number): number {
		const asked = this.fields.filter(
			(field) => field.type === 'quantity' && field.product === product && this.shows(field.id),
		)

		return asked.length === 0 ? 1 : Math.max(0, add(asked.map(({ id }) => this.number(id))))
	}

	private price(product: Field): number {
		const options = this.fields.filter((field) => field.product === product.id && field.type !== 'quantity')

		return this.ownPrice(product) + add(options.map((option) => this.cost(option)))
	}

	private ownPrice(product: Field): number {
		if (product.formula !== '') {
			return this.smallest(this.calculated(product.id))
		}
		if (product.choices.length > 0) {
			return this.cost(product)
		}

		return product.ownPrice ? this.smallest(this.number(product.id)) : product.price
	}

	private cost(field: Field): number {
		const answers = this.answers(field.id).map((answer) => answer.trim())

		return add(field.choices.filter(({ value }) => answers.includes(value.trim())).map(({ price }) => price))
	}

	private number(id: number): number {
		const answer = this.answers(id)[0]?.trim() ?? ''

		return amount.test(answer) ? Number(answer) : 0
	}

	private smallest(sum: number): number {
		const units = Math.sign(sum) * Math.round(Math.abs(sum) * 10 ** this.decimals)

		return Math.abs(units) < 2 ** 53 ? units : NaN
	}

	private value(id: number, part: string): number {
		const field = this.field(id)
		if (field === undefined || !this.shows(id)) {
			return 0
		}
		if (part === 'qty') {
			return this.quantity(id)
		}
		if (part === 'value') {
			return this.number(id)
		}
		if (field.type === 'product') {
			return this.amount(this.price(field))
		}
		if (field.formula !== '') {
			return this.calculated(id)
		}

		return field.choices.length > 0 && (part === 'price' || field.product > 0)
			? this.amount(this.cost(field))
			: this.number(id)
	}
}
