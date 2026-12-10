// Read-only browser API regression against the existing local snapshot, no generate action.
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import assert from 'node:assert/strict'
const extras = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..')
const env = Object.fromEntries(fs.readFileSync(path.join(extras, '.claude/ai_user.env'), 'utf8').split(/\r?\n/).filter(l => /=/.test(l)).map(l => { const i = l.indexOf('='); return [l.slice(0, i).trim(), l.slice(i + 1).trim()] }))
const { chromium } = await import(pathToFileURL(path.join(extras, 'GtsApiTests/node_modules/playwright/index.mjs')).href)
const browser = await chromium.launch()
try {
  const page = await browser.newPage()
  await page.goto('http://modx.local/manager/')
  await page.fill('input[name="username"]', env.AI_USERNAME)
  await page.fill('input[name="password"]', env.AI_PASSWORD)
  await page.locator('button[type="submit"], input[type="submit"]').first().click()
  await page.waitForSelector('input[name="username"]', { state: 'detached', timeout: 30000 })
  const results = await page.evaluate(async () => {
    const discovery = await (await fetch('/?gtsapi_api_path')).json()
    const eq = value => ({ operator: 'and', constraints: [{ value, matchMode: 'equals' }] })
    const read = async (table, values) => {
      const query = new URLSearchParams({ filters: JSON.stringify(Object.fromEntries(Object.entries(values).map(([k, v]) => [k, eq(v)]))), limit: '1000', offset: '0' })
      const r = await fetch(`${discovery.api_path}${table}?${query}`)
      if (!r.ok) throw new Error(`HTTP ${r.status} ${table}`)
      return r.json()
    }
    const out = []
    for (const type of [3, 1]) {
      const base = { smena_id: 3197, naryad_id: 9, zakaz_id: 0, filial_id: 2, type_job_id: type }
      out.push({ table: 'cfFlaneces', type, response: await read('cfFlaneces', base) })
      for (const size of [30, 20]) {
        const shina = `${size}/Ленск(з.т.)`
        out.push({ table: 'cfReiki', type, shina, response: await read('cfReiki', { ...base, shina }) })
      }
    }
    return out
  })
  let flanges = 0
  for (const { table, type, shina, response } of results) {
    assert.ok(response.success, response.message)
    const rows = response.data.rows.filter(r => r.id !== 'summary')
    const qty = rows.reduce((n, r) => n + Number(r.count), 0)
    if (table === 'cfFlaneces') flanges += qty
    else assert.equal(qty, ({ '3:30/Ленск(з.т.)': 116, '3:20/Ленск(з.т.)': 4, '1:30/Ленск(з.т.)': 24, '1:20/Ленск(з.т.)': 80 })[`${type}:${shina}`])
    console.log(`OK browser API ${table} type=${type} ${shina ?? ''}: ${rows.length} rows, qty=${qty}`)
  }
  assert.equal(flanges, 56)
  console.log('OK browser API total: 56 flanges, 224 rails')
} finally { await browser.close() }
