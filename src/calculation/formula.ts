// SPDX-License-Identifier: AGPL-3.0-or-later
/** The same as Formula.php, for what a visitor sees while filling in. What can't be worked out is NaN. */

/** The number for a field, and for the part of it asked for, if any. */
export type Value = (field: string, part: string) => number

interface Token {
	kind: 'number' | 'field' | 'sign'
	text: string
	part: string
}

const deepest = 50

export function result(formula: string, value: Value): number {
	const tokens = read(formula.trimEnd())
	const reader = new Reader(tokens, value)
	const total = reader.sum()

	return reader.finished() && Number.isFinite(total) ? total : NaN
}

function read(formula: string): Token[] {
	const pattern = /\s*(?:(\d+(?:\.\d+)?)|\{(?:[^{}]*:)?(\d+(?:\.\d+)?)(?::([a-z]+))?\}|([-+*/()]))/y
	const tokens: Token[] = []
	while (pattern.lastIndex < formula.length) {
		const found = pattern.exec(formula)
		if (found === null) {
			return []
		}
		const [, digits, field, part = '', sign = ''] = found
		if (digits !== undefined) {
			tokens.push({ kind: 'number', text: digits, part: '' })
		} else if (field !== undefined) {
			tokens.push({ kind: 'field', text: field, part })
		} else {
			tokens.push({ kind: 'sign', text: sign, part: '' })
		}
	}

	return tokens
}

class Reader {
	private at = 0
	private depth = 0

	constructor(
		private readonly tokens: readonly Token[],
		private readonly value: Value,
	) {}

	finished(): boolean {
		return this.at === this.tokens.length
	}

	sum(): number {
		let total = this.product()
		for (let sign = this.take('+-'); sign !== ''; sign = this.take('+-')) {
			const next = this.product()
			total += sign === '+' ? next : -next
		}

		return total
	}

	private product(): number {
		let total = this.single()
		for (let sign = this.take('*/'); sign !== ''; sign = this.take('*/')) {
			const next = this.single()
			total = sign === '*' ? total * next : next === 0 ? NaN : total / next
		}

		return total
	}

	private single(): number {
		const sign = this.take('-(')
		if (sign !== '') {
			this.depth += 1
			if (this.depth > deepest) {
				return NaN
			}
			const inside = sign === '-' ? -this.single() : this.sum()
			this.depth -= 1

			return sign === '(' && this.take(')') === '' ? NaN : inside
		}
		const token = this.tokens[this.at]
		this.at += 1
		if (token === undefined || token.kind === 'sign') {
			return NaN
		}

		return token.kind === 'number' ? Number(token.text) : this.value(token.text, token.part)
	}

	private take(signs: string): string {
		const token = this.tokens[this.at]
		if (token?.kind !== 'sign' || !signs.includes(token.text)) {
			return ''
		}
		this.at += 1

		return token.text
	}
}
