// Read only clearly labeled fields; uncertain text stays empty for review.
export function parseNationalId(text) {
    const lines = text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const patterns = {
        last_name: /^(?:last\s*name|surname|apelyido)\b\s*[:\-]?\s*/i,
        first_name: /^(?:given\s*names?|first\s*name|mga\s*pangalan)\b\s*[:\-]?\s*/i,
        middle_name: /^(?:middle\s*name|gitnang\s*apelyido)\b\s*[:\-]?\s*/i,
        sex: /^(?:sex|kasarian)\b\s*[:\-]?\s*/i,
        suffix: /^(?:suffix)\b\s*[:\-]?\s*/i,
        birth_date: /^(?:date\s*of\s*birth|birth\s*date|petsa\s*ng\s*kapanganakan)\b\s*[:\-]?\s*/i,
    };
    const result = {};
    const isLabel = line => Object.values(patterns).some(pattern => pattern.test(line));
    for (let index = 0; index < lines.length; index++) {
        for (const [key, pattern] of Object.entries(patterns)) {
            if (result[key] || !pattern.test(lines[index])) continue;
            let value = lines[index].replace(pattern, '').replace(/^\s*[/|]\s*(?:apelyido|mga pangalan|gitnang apelyido|petsa ng kapanganakan|last name|surname|given names?|first name|middle name|date of birth|birth date|sex|kasarian)\b\s*[:\-]?\s*/i, '').replace(/^\([^)]*\)\s*/, '').trim();
            if (!value || /^(?:apelyido|mga pangalan|gitnang apelyido|petsa ng kapanganakan)$/i.test(value)) {
                value = lines[index + 1] || '';
            }
            if (!value || isLabel(value)) continue;
            if (key === 'sex') {
                const normalized = value.trim().toUpperCase().replace(/\s+[^\p{L}\p{N}]+$/u, '');
                if (/^(MALE|LALAKI|M)$/.test(normalized)) result.sex = 'Male';
                else if (/^(FEMALE|BABAE|F)$/.test(normalized)) result.sex = 'Female';
            } else if (key === 'birth_date') {
                const cleaned = value.replace(/,/g, '').trim();
                const named = cleaned.match(/^(JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER)\s+(\d{1,2})\s+(\d{4})$/i);
                const iso = cleaned.match(/^(\d{4})-(\d{2})-(\d{2})$/);
                let date;
                if (named) {
                    const month = ['JANUARY','FEBRUARY','MARCH','APRIL','MAY','JUNE','JULY','AUGUST','SEPTEMBER','OCTOBER','NOVEMBER','DECEMBER'].indexOf(named[1].toUpperCase()) + 1;
                    date = `${named[3]}-${String(month).padStart(2, '0')}-${named[2].padStart(2, '0')}`;
                } else if (iso) date = cleaned;
                if (date) {
                    const parsed = new Date(`${date}T00:00:00Z`);
                    if (!Number.isNaN(parsed.valueOf()) && parsed.toISOString().slice(0, 10) === date && date <= new Date().toISOString().slice(0, 10)) result[key] = date;
                }
            } else if (/^[\p{L} .,'’\-]{2,100}$/u.test(value)) result[key] = value;
        }
    }
    return result;
}
