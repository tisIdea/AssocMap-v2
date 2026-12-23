export function matchesSite(site, search, municipalityId, availability) {
    const term = search.trim().toLocaleLowerCase();
    return (!term || [site.name, site.associationName, site.project, site.municipality].some((value) => value?.toLocaleLowerCase().includes(term)))
        && (!municipalityId || String(site.municipalityId) === municipalityId)
        && (!availability || site.accepting === (availability === 'open'));
}
