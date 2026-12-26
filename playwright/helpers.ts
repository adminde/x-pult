/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Helpers shared by the browser tests. They run against the local instance of dev/ with
 * the users of dev/seed.py and read the passwords from dev/.env, so no password is
 * written into a test.
 */

import { readFileSync } from 'node:fs'
import { type Browser, type Page, type TestInfo } from '@playwright/test'

// OC is a global Nextcloud injects into every page; it has no TypeScript declaration.
declare const OC: { generateUrl: (path: string) => string, requestToken: string }

function devEnv(): Record<string, string> {
	const env: Record<string, string> = {}
	const text = readFileSync(new URL('../dev/.env', import.meta.url), 'utf-8')
	for (const line of text.split(/\r?\n/)) {
		const match = line.match(/^\s*([A-Z_]+)\s*=\s*(.*?)\s*$/)
		if (match) {
			env[match[1]] = match[2]
		}
	}
	return env
}

export function passwordOf(user: string): string {
	const env = devEnv()
	return user === 'admin' ? env.ADMIN_PASSWORD : env.MEMBER_PASSWORD
}

/**
 * Log in through the real login form, the path a member takes.
 */
export async function login(page: Page, user: string): Promise<void> {
	await page.goto('login')
	await page.locator('#user').fill(user)
	await page.locator('#password').fill(passwordOf(user))
	await page.locator('button[type="submit"]').click()
	await page.waitForURL(/apps|dashboard|files/)

	// On a fresh account the first-run wizard opens as a modal on every page until it is
	// dismissed, and its overlay swallows the clicks meant for the app under test.
	await page.evaluate(() => fetch(OC.generateUrl('/apps/firstrunwizard/wizard'), {
		method: 'DELETE',
		headers: { requesttoken: OC.requestToken },
	}))
}

/**
 * Set the speed of the recording by an entry of its list, such as "75 %".
 */
export async function chooseSpeed(page: Page, name: string): Promise<void> {
	await page.getByRole('button', { name: 'Choose a speed' }).click()
	await page.getByRole('option', { name, exact: true }).click()
}

/**
 * A call of the app's JSON API from a page where the user is logged in.
 */
export async function api(page: Page, method: string, path: string, body?: unknown): Promise<{ status: number, data: any }> {
	return page.evaluate(async ([method, path, body]) => {
		const response = await fetch(OC.generateUrl(path), {
			method,
			headers: { requesttoken: OC.requestToken, 'Content-Type': 'application/json' },
			body: body === undefined ? undefined : JSON.stringify(body),
		})
		return { status: response.status, data: await response.json().catch(() => null) }
	}, [method, path, body] as const)
}

/**
 * Runs the steps as the user on a page of its own, for the hooks that save and restore the
 * settings a test file changes, whatever its tests do.
 */
export async function asUser<T>(browser: Browser, testInfo: TestInfo, user: string, steps: (page: Page) => Promise<T>): Promise<T> {
	const page = await browser.newPage({ baseURL: testInfo.project.use.baseURL })
	try {
		await login(page, user)
		return await steps(page)
	} finally {
		await page.close()
	}
}
