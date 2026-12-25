@props(['routeName'])
<section id="map-directions" class="map-app-panel map-directions" data-route-panel
    data-route-url="{{ route($routeName, ['site' => '__site__']) }}" aria-labelledby="map-directions-heading" hidden>
    <header>
        <h2 id="map-directions-heading">How to get there</h2>
        <button type="button" data-route-close aria-label="Close directions and return to site" title="Close directions">
            ×
        </button>
    </header>
    <div class="map-app-panel-body map-directions-body">
        <form data-route-form method="POST" class="grid gap-3">
            @csrf
            <dl class="map-directions-points">
                <div>
                    <dt><x-icon name="map-pin-outline" /> Starting point</dt>
                    <dd data-route-start>Choose where to start</dd>
                </div>
                <div>
                    <dt><x-icon name="map-pin-outline" /> Destination</dt>
                    <dd data-route-destination></dd>
                </div>
            </dl>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" data-route-gps>Use my location</button>
                <button type="button" data-route-pick aria-pressed="false">Pick on map</button>
            </div>
            <fieldset class="map-directions-modes">
                <legend>Travel mode</legend>
                <div class="grid grid-cols-2 gap-2">
                    <label><input type="radio" name="mode" value="drive" checked> Drive</label>
                    <label><input type="radio" name="mode" value="walk"> Walk</label>
                </div>
            </fieldset>
            <p class="map-route-consent">Show route sends your start and the site coordinates to Mapbox.</p>
            <button type="submit" data-route-submit disabled>Show route</button>
        </form>
        <p data-route-status role="status"></p>
        <section data-route-result class="map-directions-result" aria-label="Route results" hidden>
            <div data-route-partial hidden>
                <p data-route-partial-note></p>
                <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a>
            </div>
            <dl class="map-directions-metrics">
                <div><dt>Estimated time</dt><dd data-route-duration></dd></div>
                <div><dt>Distance</dt><dd data-route-distance></dd></div>
            </dl>
            <details open>
                <summary>Turn-by-turn directions</summary>
                <ol data-route-steps></ol>
            </details>
            <button type="button" data-route-clear>Clear route</button>
        </section>
    </div>
</section>
