// Classement des projets dans la barre latérale (src/utils/projectLayout.js) — npm test
import { test } from 'node:test'
import assert from 'node:assert'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../../src/utils/projectLayout.js', import.meta.url), 'utf8')
const L = await import('data:text/javascript;base64,' + Buffer.from(src).toString('base64'))
const ids = (t) => t.map((i) => i.id)
const projects = [1, 2, 3, 4].map((id) => ({ id }))

test('nouveaux projets ajoutés à la suite, projets supprimés retirés', () => {
	assert.deepStrictEqual(ids(L.normalize([], projects)), [1, 2, 3, 4])
	const t = L.normalize([{ type: 'project', id: 9 }, { type: 'folder', id: 'x', name: 'X', projects: [9, 3] }], projects)
	assert.deepStrictEqual(t, [{ type: 'folder', id: 'x', name: 'X', projects: [3] }, { type: 'project', id: 1 }, { type: 'project', id: 2 }, { type: 'project', id: 4 }])
})

test('dossiers : ranger, monter, descendre, sortir, supprimer', () => {
	let t = L.addFolder(L.normalize([], projects), 'Clients', 'fa')
	t = L.moveToFolder(L.moveToFolder(t, 2, 'fa'), 4, 'fa')
	assert.deepStrictEqual(t[0].projects, [2, 4])
	assert.deepStrictEqual(ids(t.slice(1)), [1, 3])
	t = L.move(t, { type: 'project', id: 4 }, -1)
	assert.deepStrictEqual(t[0].projects, [4, 2])
	assert.ok(!L.canMove(t, { type: 'project', id: 4 }, -1))
	assert.ok(L.canMove(t, { type: 'project', id: 4 }, 1))
	t = L.move(t, { type: 'folder', id: 'fa' }, 1)
	assert.deepStrictEqual(ids(t), [1, 'fa', 3])
	t = L.moveToFolder(t, 4, null)
	assert.deepStrictEqual(ids(t), [1, 'fa', 4, 3])
	t = L.removeFolder(t, 'fa')
	assert.deepStrictEqual(ids(t), [1, 2, 4, 3])
})

test('les éléments masqués (filtre, archives) restent en place', () => {
	const t = L.move([{ type: 'project', id: 1 }, { type: 'project', id: 2 }, { type: 'project', id: 3 }], { type: 'project', id: 3 }, -1, (i) => i.id !== 2)
	assert.deepStrictEqual(ids(t), [3, 1, 2])
	assert.ok(!L.canMove(t, { type: 'project', id: 3 }, -1))
})
