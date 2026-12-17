function parseBirthDate(value) {
    const cleaned = value.replace(/,/g, '').trim();
    const named = cleaned.match(/^(JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER)\s+(\d{1,2})\s+(\d{4})$/i);
    const dayFirst = cleaned.match(/^(\d{1,2})\s+(JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER)\s+(\d{4})$/i);
    const iso = cleaned.match(/^(\d{4})[-/](\d{2})[-/](\d{2})$/);
    let date;
    if (named) {
        const month = ['JANUARY','FEBRUARY','MARCH','APRIL','MAY','JUNE','JULY','AUGUST','SEPTEMBER','OCTOBER','NOVEMBER','DECEMBER'].indexOf(named[1].toUpperCase()) + 1;
        date = `${named[3]}-${String(month).padStart(2, '0')}-${named[2].padStart(2, '0')}`;
    } else if (dayFirst) {
        const month = ['JANUARY','FEBRUARY','MARCH','APRIL','MAY','JUNE','JULY','AUGUST','SEPTEMBER','OCTOBER','NOVEMBER','DECEMBER'].indexOf(dayFirst[2].toUpperCase()) + 1;
        date = `${dayFirst[3]}-${String(month).padStart(2, '0')}-${dayFirst[1].padStart(2, '0')}`;
    } else if (iso) date = `${iso[1]}-${iso[2]}-${iso[3]}`;
    if (date) {
        const parsed = new Date(`${date}T00:00:00Z`);
        if (!Number.isNaN(parsed.valueOf()) && parsed.toISOString().slice(0, 10) === date && date <= new Date().toISOString().slice(0, 10)) return date;
    }
}

// Read only clearly labeled fields; uncertain text stays empty for review.
export function parseNationalId(text, type = 'PhilSys ID') {
    const lines = text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const patterns = {
        last_name: /^(?:last\s*name|surname|apelyido)\b\s*[:\-]?\s*/i,
        first_name: /^(?:given\s*names?|first\s*name|mga\s*pangalan|pangalan)\b\s*[:\-]?\s*/i,
        middle_name: /^(?:middle\s*name|(?:pang)?gitnang\s*apelyido)\b\s*[:\-]?\s*/i,
        sex: /^(?:sex|kasarian|gender)\b\s*[:\-]?\s*/i,
        suffix: /^(?:suffix)\b\s*[:\-]?\s*/i,
        birth_date: /^(?:date\s*of\s*birth|birth\s*date|petsa\s*ng\s*kapanganakan)\b\s*[:\-]?\s*/i,
    };
    const result = {};
    // The license prints the person's name together, in surname, given-name order.
    if (type === "Driver's license") {
        const nameHeading = /^last\s*name\s*[.,]?\s*first\s*name\s*[.,]?\s*middle\s*name\b\s*[:.]?\s*/i;
        const heading = lines.findIndex(line => nameHeading.test(line));
        const name = heading < 0 ? '' : lines[heading].replace(nameHeading, '') || lines[heading + 1] || '';
        const parts = name.split(',').map(value => value.trim());
        if (parts.length === 2 && parts.every(value => /^[\p{L} .'’\-]{2,100}$/u.test(value))) {
            result.last_name = parts[0];
            result.first_name = parts[1];
        } else if (parts.length === 3 && parts.every(value => /^[\p{L} .'’\-]{2,100}$/u.test(value))) {
            [result.last_name, result.first_name, result.middle_name] = parts;
        }
        // Read sex only from the columns before the birth date, so later marks cannot be mistaken for sex.
        const details = lines.findIndex(line => /\bnationality\b.*\b(?:sex|gender)\b.*\bdate\s+of\s+birth\b/i.test(line));
        if (details >= 0) {
            const row = lines[details + 1] || '';
            const dates = [...row.matchAll(/\b\d{4}\s*[-/]\s*\d{2}\s*[-/]\s*\d{2}\b/g)];
            if (dates.length === 1) {
                const birthDate = parseBirthDate(dates[0][0].replace(/\s/g, ''));
                if (birthDate) result.birth_date = birthDate;
            }
            const beforeDate = dates.length === 1 ? row.slice(0, dates[0].index) : row;
            const sexes = [...beforeDate.toUpperCase().matchAll(/\b(?:MALE|FEMALE|M|F)\b/g)].map(match => match[0]);
            if (sexes.length === 1) result.sex = /^(?:F|FEMALE)$/.test(sexes[0]) ? 'Female' : 'Male';
        }
    }
    const isLabel = line => Object.values(patterns).some(pattern => pattern.test(line));
    for (let index = 0; index < lines.length; index++) {
        for (const [key, pattern] of Object.entries(patterns)) {
            if (result[key] || !pattern.test(lines[index])) continue;
            if (type === "Driver's license" && /^last\s*name\s*[.,]?\s*first\s*name\b/i.test(lines[index])) continue;
            let value = lines[index].replace(pattern, '').replace(/^\s*[/|]\s*(?:apelyido|pangalan|mga pangalan|gitnang apelyido|petsa ng kapanganakan|last name|surname|given names?|first name|middle name|date of birth|birth date|sex|kasarian|gender)\b\s*[:\-]?\s*/i, '').replace(/^\([^)]*\)\s*/, '').trim();
            // On voter IDs decorative marks beside a label can be recognized as text.
            // Use the following line for names instead of accepting those marks as names.
            if (type === "Voter's ID" && ['first_name', 'middle_name', 'last_name'].includes(key) && !/[:]/.test(lines[index])) value = '';
            if (key === 'sex' && /^(?:civil\s+status)$/i.test(value) && /^(?:male|female|lalaki|babae|m|f)\b/i.test(lines[index + 1] || '')) value = lines[index + 1].match(/^(male|female|lalaki|babae|m|f)\b/i)[1];
            if (!value || /^(?:apelyido|mga pangalan|gitnang apelyido|petsa ng kapanganakan)$/i.test(value)) {
                value = lines[index + 1] || '';
            }
            if (!value || isLabel(value)) continue;
            if (key === 'sex') {
                const normalized = value.trim().toUpperCase().replace(/\s+[^\p{L}\p{N}]+$/u, '');
                if (/^(MALE|LALAKI|M)$/.test(normalized)) result.sex = 'Male';
                else if (/^(FEMALE|BABAE|F)$/.test(normalized)) result.sex = 'Female';
            } else if (key === 'birth_date') {
                const date = parseBirthDate(value);
                if (date) result[key] = date;
            } else if ((/^[\p{L} .,'’\-]{2,100}$/u.test(value) && !(type === "Voter's ID" && (/\s[\p{L}]$/u.test(value) || value !== value.toLocaleUpperCase()))) || (key === 'middle_name' && /^[\p{L}]$/u.test(value))) result[key] = value;
        }
    }
    return result;
}
