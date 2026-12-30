import { describe, expect, it } from 'vitest';
import {
	decodeCsv,
	detectDateOrder,
	guessMapping,
	mapRow,
	parseCsv,
	toCsv,
} from '../../scripts/backend/src/lib/csv.js';

const fields = [
	'title',
	'description',
	'start_date',
	'start_time',
	'end_date',
	'end_time',
	'all_day',
	'location',
	'address',
	'image',
].map((key) => ({ key, label: key }));
const bytes = (...values) => new Uint8Array(values).buffer;
const cells = (text) => parseCsv(text).rows.map((row) => row.cells);

describe('reading the bytes of a file', () => {
	it('reads UTF-8 with and without a mark, and UTF-16 from Excel', () => {
		const text = 'Title\nCafé مهرجان';
		expect(decodeCsv(new TextEncoder().encode(text).buffer)).toBe(text);
		expect(parseCsv(decodeCsv(new TextEncoder().encode('\uFEFF' + text).buffer)).headers).toEqual(['Title']);
		expect(decodeCsv(bytes(0xff, 0xfe, 0x41, 0, 0xe9, 0))).toBe('Aé');
	});

	it('falls back to the old encoding of the site language', () => {
		expect(decodeCsv(bytes(0x43, 0x61, 0x66, 0xe9))).toBe('Café');
		expect(decodeCsv(bytes(0xe3, 0xd1), 'ar')).toBe('مر');
		expect(decodeCsv(bytes(0xcc, 0xe8), 'ru_RU')).toBe('Ми');
	});
});

describe('reading rows', () => {
	it('keeps separators, quotes and line breaks inside quotes', () => {
		expect(cells('a,b\r\n"x, y","He said ""hi""\r\nand left"\r\n')).toEqual([
			['x, y', 'He said "hi"\r\nand left'],
		]);
	});

	it('leaves a quotation mark in the middle of a cell alone', () => {
		expect(cells('a,b\n6" pipe,5" nail')).toEqual([['6" pipe', '5" nail']]);
	});

	it('finds the separator', () => {
		expect(cells('a;b;c\n1,5;2;3')).toEqual([['1,5', '2', '3']]);
		expect(cells('a\tb\nx, y\tz')).toEqual([['x, y', 'z']]);
		expect(cells('a|b\n1|2')).toEqual([['1', '2']]);
		expect(cells('sep=;\na;b\n1;2')).toEqual([['1', '2']]);
		expect(cells('Title\nOne, two')).toEqual([['One, two']].map(([v]) => v.split(',')));
	});

	it('keeps spreadsheet row numbers past empty rows and line breaks', () => {
		const { rows } = parseCsv('a,b\n,\n"x\ny",1\n\n z,2\n,\n');
		expect(rows.map((row) => row.row)).toEqual([3, 5]);
	});

	it('drops empty columns at the end but keeps unnamed ones in use', () => {
		expect(parseCsv('a,b,,\n1,2,,').headers).toEqual(['a', 'b']);
		expect(parseCsv('a,,\n1,2,').headers).toEqual(['a', '']);
	});

	it('names what is wrong with a file', () => {
		expect(parseCsv('').error).toBe('empty');
		expect(parseCsv(' \n ,').error).toBe('empty');
		expect(parseCsv('PK\u0003\u0004xl').error).toBe('binary');
		expect(parseCsv('a,b\n"x,1\ny,2').error).toBe('unclosed');
		expect(parseCsv('a,b\n').error).toBe('no-rows');
		expect(parseCsv('Concert,12/06/2027\nFair,13/06/2027').error).toBe('no-headers');
	});

	it('reads back what it writes', () => {
		const rows = [['a', 'b'], ['x, "y"\nz', 'é']];
		expect(cells(toCsv(rows))).toEqual([rows[1]]);
	});

	it('reads thousands of rows quickly', () => {
		const text = 'Title,Date\n' + '"A, b",2027-01-01\n'.repeat(5000);
		const from = Date.now();
		expect(parseCsv(text).rows).toHaveLength(5000);
		expect(Date.now() - from).toBeLessThan(1000);
	});
});

describe('matching columns', () => {
	const match = (headers) => {
		const mapping = guessMapping(headers, fields);
		return Object.fromEntries(
			Object.entries(mapping).map(([key, index]) => [key, headers[index]])
		);
	};

	it('knows the columns of The Events Calendar and Google Calendar', () => {
		expect(
			match(['EVENT NAME', 'EVENT VENUE NAME', 'EVENT START DATE', 'EVENT START TIME', 'EVENT END DATE', 'EVENT END TIME', 'ALL DAY EVENT', 'EVENT DESCRIPTION', 'EVENT FEATURED IMAGE', 'EVENT CATEGORY'])
		).toEqual({
			title: 'EVENT NAME',
			location: 'EVENT VENUE NAME',
			start_date: 'EVENT START DATE',
			start_time: 'EVENT START TIME',
			end_date: 'EVENT END DATE',
			end_time: 'EVENT END TIME',
			all_day: 'ALL DAY EVENT',
			description: 'EVENT DESCRIPTION',
			image: 'EVENT FEATURED IMAGE',
		});
		expect(match(['Subject', 'Start Date', 'Start Time', 'All Day Event']).title).toBe('Subject');
	});

	it('reads other spellings and leaves unknown columns out', () => {
		expect(match(['start_date', 'eventName', 'End-Time', 'Price'])).toEqual({
			title: 'eventName',
			start_date: 'start_date',
			end_time: 'End-Time',
		});
	});

	it('knows the names in the site language, accents or not', () => {
		expect(guessMapping(['Debut', 'Titre'], [{ key: 'title', label: 'Titre' }, { key: 'start_date', label: 'Début' }])).toEqual({ title: 1, start_date: 0 });
	});

	it('never uses a column twice', () => {
		const used = Object.values(guessMapping(['Event', 'Date', 'Date'], fields));
		expect(new Set(used).size).toBe(used.length);
	});

	it('hands over only matched cells', () => {
		expect(mapRow({ row: 4, cells: [' a ', 'b'] }, { title: 0, image: 5 })).toEqual({ row: 4, title: 'a', image: '' });
	});
});

describe('telling day first from month first', () => {
	it('decides when a number is over 12', () => {
		expect(detectDateOrder(['03/04/2027', '31/12/2027'])).toEqual({ numeric: true, order: 'dmy' });
		expect(detectDateOrder(['3/4/27', '12/31/27 6:00 PM'])).toEqual({ numeric: true, order: 'mdy' });
		expect(detectDateOrder(['٣١/١٢/٢٠٢٧'])).toEqual({ numeric: true, order: 'dmy' });
	});

	it('says so when it cannot tell, or does not need to', () => {
		expect(detectDateOrder(['03/04/2027'])).toEqual({ numeric: true, order: '' });
		expect(detectDateOrder(['2027-04-03', 'March 4, 2027', ''])).toEqual({ numeric: false, order: '' });
	});
});
