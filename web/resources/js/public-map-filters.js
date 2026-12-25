export function matchesSite(site, search, municipality, availability, species = '', farmingMethod = '') {
    const term = search.trim().toLocaleLowerCase();
    return (!term || [site.name, site.associationName, site.project, site.municipality].some((value) => value?.toLocaleLowerCase().includes(term)))
        && (!municipality || site.municipality === municipality)
        && (!species || site.species === species)
        && (!farmingMethod || site.farmingMethod === farmingMethod)
        && (!availability || site.accepting === (availability === 'open'));
}
