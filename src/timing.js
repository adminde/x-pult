/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The times of the bars, tempo and rehearsal marks that X-Satz writes into its MP3s. They
 * stand in the ID3 tag at the start of the file, so the browser reads them there itself: the
 * bars and the tempo marks as JSON in a text frame each, the rehearsal marks as chapters
 * listed by a table of contents.
 */

// The names X-Satz gives its frames of bars and tempo marks and its table of contents.
// Chapters written by other programs are not rehearsal marks and stay out.
const BARS_FRAME = 'X-Satz bars'
const TEMPI_FRAME = 'X-Satz tempi'
const TOC_ID = 'toc'

const HEADER_SIZE = 10
// The largest tag that is loaded: the largest cover picture a folder can have, 5 MiB, and room
// for the rest. Anything larger is no tag of X-Satz.
const MAX_TAG_SIZE = 6 * 1024 * 1024

/**
 * @typedef {{ number: string, start: number, end: number }} Bar a bar in the order it is played
 * @typedef {{ title: string, start: number }} Mark a rehearsal mark
 * @typedef {{ perMinute: number, start: number }} Tempo a tempo mark with the number the score
 *   writes, whatever note value it counts
 * @typedef {{ bars: Bar[], marks: Mark[], tempi: Tempo[] }} Timing the times in seconds
 */

/**
 * The times of the bars of an MP3, null if it has none or they cannot be read.
 *
 * Only the tag is loaded, not the recording. It never fails: without times the player still
 * plays.
 *
 * @param {string} url the URL of the MP3
 * @return {Promise<Timing|null>}
 */
export async function fetchTiming(url) {
	try {
		const header = await fetchRange(url, 0, HEADER_SIZE)
		const size = tagSize(header)
		if (size === 0 || size > MAX_TAG_SIZE) {
			return null
		}
		return parseTiming(await fetchRange(url, HEADER_SIZE, size))
	} catch (error) {
		console.warn('The times of the bars could not be read', error)
		return null
	}
}

async function fetchRange(url, start, length) {
	const response = await fetch(url, { headers: { Range: `bytes=${start}-${start + length - 1}` } })
	if (response.status !== 206) {
		// Without ranges the answer is the whole recording, which nobody waits for.
		await response.body?.cancel()
		throw new Error(`HTTP ${response.status} instead of a part of the file`)
	}
	return new Uint8Array(await response.arrayBuffer())
}

/**
 * The size of the tag behind its header, 0 if there is none X-Satz could have written: it
 * writes version 2.3 without any flags.
 *
 * @param {Uint8Array} header the first bytes of the file
 * @return {number}
 */
function tagSize(header) {
	if (header.length < HEADER_SIZE || latin1(header.subarray(0, 3)) !== 'ID3' || header[3] !== 3 || header[5] !== 0) {
		return 0
	}
	// Seven bits a byte, so that the size never looks like the start of an MPEG frame.
	return header.subarray(6, 10).reduce((size, byte) => size * 128 + (byte & 0x7f), 0)
}

/**
 * @param {Uint8Array} bytes the frames of the tag
 * @return {Timing|null}
 */
function parseTiming(bytes) {
	let bars = []
	let tempi = []
	let listed = []
	const chapters = new Map()
	for (const { id, data } of frames(bytes)) {
		if (id === 'TXXX') {
			const [description, value] = texts(data)
			if (description === BARS_FRAME) {
				bars = JSON.parse(value).map(([number, start, end]) => ({ number: String(number), start: seconds(start), end: seconds(end) }))
			} else if (description === TEMPI_FRAME) {
				tempi = JSON.parse(value).map(([start, perMinute]) => ({ perMinute: positive(perMinute), start: seconds(start) }))
			}
		} else if (id === 'CTOC') {
			const { name, rest } = named(data)
			if (name === TOC_ID) {
				// A byte of flags and one with the number of entries stand before the names.
				listed = latin1(rest.subarray(2)).split('\0').slice(0, rest[1])
			}
		} else if (id === 'CHAP') {
			const { name, rest } = named(data)
			// Start and end in milliseconds and two offsets in the file, four bytes each,
			// stand before the frame with the title.
			const title = [...frames(rest.subarray(16))].find((frame) => frame.id === 'TIT2')
			chapters.set(name, {
				title: title === undefined ? '' : texts(title.data)[0],
				start: seconds(uint32(rest, 0)),
			})
		}
	}
	if (bars.length === 0) {
		return null
	}
	const marks = listed.map((name) => chapters.get(name)).filter((mark) => mark !== undefined)
	return { bars, marks: marks.sort((one, other) => one.start - other.start), tempi }
}

function* frames(bytes) {
	let at = 0
	// Padding of zeros fills the tag behind its last frame.
	while (at + HEADER_SIZE <= bytes.length && bytes[at] !== 0) {
		const start = at + HEADER_SIZE
		const end = start + uint32(bytes, at + 4)
		if (end > bytes.length) {
			throw new Error('A frame of the tag is longer than the tag')
		}
		yield { id: latin1(bytes.subarray(at, at + 4)), data: bytes.subarray(start, end) }
		at = end
	}
}

/**
 * The texts of a text frame, whose first byte names the encoding.
 *
 * @param {Uint8Array} data the content of the frame
 * @return {string[]}
 */
function texts(data) {
	// UTF-16 brings a byte order mark for each text, UTF-8 is not part of version 2.3.
	if (data[0] !== 1) {
		return latin1(data.subarray(1)).split('\0')
	}
	const found = []
	let start = 1
	for (let at = 1; at < data.length; at += 2) {
		if (data[at] === 0 && data[at + 1] === 0) {
			found.push(utf16(data.subarray(start, at)))
			start = at + 2
		}
	}
	found.push(utf16(data.subarray(start)))
	return found
}

function utf16(bytes) {
	return new TextDecoder(bytes[0] === 0xfe && bytes[1] === 0xff ? 'utf-16be' : 'utf-16le').decode(bytes)
}

// Splits the name off that a chapter frame starts with, closed by a zero.
function named(data) {
	const end = data.indexOf(0)
	return { name: latin1(data.subarray(0, end)), rest: data.subarray(end + 1) }
}

function latin1(bytes) {
	let text = ''
	for (const byte of bytes) {
		text += String.fromCharCode(byte)
	}
	return text
}

function uint32(bytes, at) {
	return new DataView(bytes.buffer, bytes.byteOffset + at, 4).getUint32(0)
}

function seconds(milliseconds) {
	if (!Number.isFinite(milliseconds)) {
		throw new Error(`"${milliseconds}" is not a time`)
	}
	return milliseconds / 1000
}

function positive(perMinute) {
	if (!(Number.isFinite(perMinute) && perMinute > 0)) {
		throw new Error(`"${perMinute}" is not a tempo`)
	}
	return perMinute
}

/**
 * The index of the last bar, mark or tempo that has started at a time, -1 before the first one.
 *
 * @param {{ start: number }[]} list bars, marks or tempi in the order they are played
 * @param {number} time the time in seconds
 * @return {number}
 */
export function indexAt(list, time) {
	return list.findLastIndex(({ start }) => reached(start, time))
}

/**
 * Whether a recording has reached a moment. Browsers round the time they are set to, so the
 * start of a bar may read a little early right after a jump to it.
 *
 * @param {number} moment the moment in seconds
 * @param {number} time the time of the recording in seconds
 * @return {boolean}
 */
export function reached(moment, time) {
	return moment <= time + 0.02
}
