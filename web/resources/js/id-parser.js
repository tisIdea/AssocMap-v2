function parseBirthDate(value) {
    const cleaned = value.replace(/,/g, '').trim();
    const named = cleaned.match(/^(JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER)\s+(\d{1,2})\s+(\d{4})$/i);
    const dayFirst = cleaned.match(/^(\d{1,2})\s+(JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER)\s+(\d{4})$/i);
    const iso = cleaned.match(/^(\d{4})[-/](\d{2})[-/](\d{2})$/);
    const date = named ? namedDate(named[1], named[2], named[3])
        : dayFirst ? namedDate(dayFirst[2], dayFirst[1], dayFirst[3])
        : iso?.slice(1).join('-');
    if (!date) return;

    const parsed = new Date(`${date}T00:00:00Z`);
    if (Number.isNaN(parsed.valueOf()) || parsed.toISOString().slice(0, 10) !== date) return;
    if (date <= new Date().toISOString().slice(0, 10)) return date;
}

const months = ['JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'];

function namedDate(monthName, day, year) {
    const month = months.indexOf(monthName.toUpperCase()) + 1;
    return `${year}-${String(month).padStart(2, '0')}-${day.padStart(2, '0')}`;
}

const patterns = {
    last_name: /^(?:last\s*name|surname|apelyido)\b\s*[:\-]?\s*/i,
    first_name: /^(?:given\s*names?|first\s*name|mga\s*pangalan|pangalan)\b\s*[:\-]?\s*/i,
    middle_name: /^(?:middle\s*name|(?:pang)?gitnang\s*apelyido)\b\s*[:\-]?\s*/i,
    sex: /^(?:sex|kasarian|gender)\b\s*[:\-]?\s*/i,
    suffix: /^(?:suffix)\b\s*[:\-]?\s*/i,
    birth_date: /^(?:date\s*of\s*birth|birth\s*date|petsa\s*ng\s*kapanganakan)\b\s*[:\-]?\s*/i,
};

// Read only clearly labeled fields; uncertain text stays empty for review.
export function parseNationalId(text, type = 'PhilSys ID') {
    const lines = text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const result = {};
    if (type === "Driver's license") readLicenseRows(lines, result);
    for (let index = 0; index < lines.length; index++) {
        applyLabel(result, lines, index, type);
    }
    return result;
}

function applyLabel(result, lines, index, type) {
    let line = lines[index];
    let following = lines[index + 1] || '';
    // A cropped PhilSys image can leave just the end of the Filipino heading.
    if (type === 'PhilSys ID' || type === 'ePhilID') {
        const clipped = line.match(/^([a-z]{3,})\s*[/|]\s*(date\s*of\s*birth\b.*)$/i);
        if (clipped && 'kapanganakan'.endsWith(clipped[1].toLowerCase())) line = clipped[2];
        if (patterns.birth_date.test(line) && following === '-') following = lines[index + 2] || '';
    }
    if (type === "Driver's license" && /^last\s*name\s*[.,]?\s*first\s*name\b/i.test(line)) return;
    const label = Object.entries(patterns).find(([, pattern]) => pattern.test(line));
    if (!label) return;
    const [key, pattern] = label;
    if (result[key]) return;
    const value = labeledValue(line, following, { key, pattern, voter: type === "Voter's ID" });
    if (value) result[key] = value;
}

function readLicenseRows(lines, result) {
    readLicenseName(lines, result);
    const details = lines.findIndex(line => /\bnationality\b.*\b(?:sex|gender)\b.*\bdate\s+of\s+birth\b/i.test(line));
    if (details < 0) return;
    const row = lines[details + 1] || '';
    const dates = [...row.matchAll(/\b\d{4}\s*[-/]\s*\d{2}\s*[-/]\s*\d{2}\b/g)];
    if (dates.length === 1) {
        const date = parseBirthDate(dates[0][0].replace(/\s/g, ''));
        if (date) result.birth_date = date;
    }
    const beforeDate = dates.length === 1 ? row.slice(0, dates[0].index) : row;
    const sexes = [...beforeDate.toUpperCase().matchAll(/\b(?:MALE|FEMALE|M|F)\b/g)].map(match => match[0]);
    if (sexes.length === 1) result.sex = readSex(sexes[0]);
}

function readLicenseName(lines, result) {
    const nameHeading = /^last\s*name\s*[.,]?\s*first\s*name\s*[.,]?\s*middle\s*name\b\s*[:.]?\s*/i;
    const heading = lines.findIndex(line => nameHeading.test(line));
    if (heading < 0) return;
    const name = lines[heading].replace(nameHeading, '') || lines[heading + 1] || '';
    const parts = name.split(',').map(value => value.trim());
    if (parts.length < 2 || parts.length > 3) return;
    if (!parts.every(value => /^[\p{L} .'?\-]{2,100}$/u.test(value))) return;
    [result.last_name, result.first_name] = parts;
    if (parts.length === 3) result.middle_name = parts[2];
}

function labeledValue(line, following, { key, pattern, voter }) {
    const labelValue = line.replace(pattern, '')
        .replace(/^\s*[/|]\s*(?:apelyido|pangalan|mga pangalan|gitnang apelyido|petsa ng kapanganakan|last name|surname|given names?|first name|middle name|date of birth|birth date|sex|kasarian|gender)\b\s*[:\-]?\s*/i, '')
        .replace(/^\([^)]*\)\s*/, '').trim();
    const value = fieldCandidate(line, following, labelValue, { key, voter });
    if (!value || Object.values(patterns).some(label => label.test(value))) return;

    if (key === 'sex') return readSex(value);
    if (key === 'birth_date') return parseBirthDate(value);
    return readName(value, key, voter);
}

function fieldCandidate(line, following, value, { key, voter }) {
    // Voter ID labels without a colon can contain decorative marks OCR mistakes for names.
    const voterName = voter && ['first_name', 'middle_name', 'last_name'].includes(key);
    if (voterName && !/[:]/.test(line)) return following;
    if (!value || /^(?:apelyido|mga pangalan|gitnang apelyido|petsa ng kapanganakan)$/i.test(value)) return following;
    if (key !== 'sex') return value;
    return sexCandidate(value, following);
}

function sexCandidate(value, following) {
    if (!/^civil\s+status$/i.test(value)) return value;
    return following.match(/^(male|female|lalaki|babae|m|f)\b/i)?.[1] ?? value;
}

function readSex(value) {
    const normalized = value.trim().toUpperCase().replace(/\s+[^\p{L}\p{N}]+$/u, '');
    if (/^(MALE|LALAKI|M)$/.test(normalized)) return 'Male';
    if (/^(FEMALE|BABAE|F)$/.test(normalized)) return 'Female';
}

function readName(value, key, voter) {
    if (key === 'middle_name' && /^[\p{L}]$/u.test(value)) return value;
    if (!/^[\p{L} .,'?\-]{2,100}$/u.test(value)) return;
    const voterNameLooksUncertain = /\s[\p{L}]$/u.test(value) || value !== value.toLocaleUpperCase();
    if (!voter || !voterNameLooksUncertain) return value;
}
