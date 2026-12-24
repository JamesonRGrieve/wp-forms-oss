// SPDX-License-Identifier: AGPL-3.0-or-later
/** Moves the fields of a form around in the editor. The server only reads the number in each field's own box. */

function renumber(list: Element): void {
	const places = list.querySelectorAll<HTMLInputElement>('input[name$="[place]"]')
	places.forEach((place, at) => {
		place.value = String(at + 1)
	})
}

function button(text: string, label: string, press: () => void): HTMLButtonElement {
	const made = document.createElement('button')
	made.type = 'button'
	made.className = 'button'
	made.textContent = text
	made.title = label
	made.setAttribute('aria-label', label)
	made.addEventListener('click', press)
	return made
}

function movable(list: HTMLElement): void {
	let dragged: Element | null = null
	for (const item of list.children) {
		const name = item.querySelector('summary')?.textContent ?? ''
		const up = button('↑', `${list.dataset.up ?? ''}: ${name}`, () => {
			item.previousElementSibling?.before(item)
			renumber(list)
			up.focus()
		})
		const down = button('↓', `${list.dataset.down ?? ''}: ${name}`, () => {
			item.nextElementSibling?.after(item)
			renumber(list)
			down.focus()
		})
		// Only the handle can be dragged: otherwise nobody could mark text in the boxes any more.
		const handle = document.createElement('span')
		handle.textContent = '⠿'
		handle.draggable = true
		handle.style.cssText = 'cursor:grab;padding:0.5em'
		handle.setAttribute('aria-hidden', 'true')
		handle.addEventListener('dragstart', () => {
			dragged = item
		})
		handle.addEventListener('dragend', () => {
			dragged = null
		})
		item.addEventListener('dragover', (event) => {
			if (dragged === null) {
				return
			}
			event.preventDefault()
			if (dragged !== item) {
				const below = dragged.compareDocumentPosition(item) === Node.DOCUMENT_POSITION_FOLLOWING
				item[below ? 'after' : 'before'](dragged)
				renumber(list)
			}
		})
		item.prepend(handle)
		item.append(up, down)
	}
}

/** One more choice of a new field, right after the last one. */
function several(first: HTMLElement): void {
	let last = first
	const more = button(first.dataset.formbuilderMore ?? '', first.dataset.formbuilderMore ?? '', () => {
		const copy = document.createElement('p')
		copy.innerHTML = first.innerHTML
		last.after(copy)
		last = copy
		copy.querySelector('select')?.focus()
	})
	first.after(more)
}

document.querySelectorAll<HTMLElement>('[data-formbuilder-fields]').forEach(movable)
document.querySelectorAll<HTMLElement>('[data-formbuilder-more]').forEach(several)

export {}
