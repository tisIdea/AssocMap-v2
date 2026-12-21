export function matchesSite(site, search, municipality, availability) {
    const term = search.trim().toLocaleLowerCase();
    return (!term || [site.name, site.associationName, site.project, site.municipality].some((value) => value?.toLocaleLowerCase().includes(term)))
        && (!municipality || site.municipality === municipality)
        && (!availability || site.accepting === (availability === 'open'));
}
