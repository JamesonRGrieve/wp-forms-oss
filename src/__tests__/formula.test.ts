// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it } from 'vitest'
import { result } from '../calculation/formula'

const value = (field: string, part: string): number => (part === 'qty' ? 2 : Number(field) * 10)

describe('a formula', () => {
	it.each([
		['1 + 2 * 3', 7],
		['(1 + 2) * 3', 9],
		['8 - 2 - 1', 5],
		['8 / 4 / 2 ', 1],
		['-2 * -(3 - 1.5)', 3],
		['{3} + {Rooms: 2:4:qty} + {1.3}', 45],
	])('works out %s', (formula, expected) => {
		expect(result(formula, value)).toBe(expected)
	})

	it.each(['', '1 +', '(1', '1)', '1 / 0', '2 3', '* 2', 'alert(1)', '{x}', `${'('.repeat(51)}1${')'.repeat(51)}`])(
		'gives no wrong amount for %s',
		(formula) => {
			expect(result(formula, value)).toBeNaN()
		},
	)
})
