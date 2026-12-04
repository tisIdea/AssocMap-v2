# Association Registration Reference browser test log

December 3, 2026 · Microsoft Edge 158.0.4370.45 · Local Laravel on loopback

The run used disposable SQLite data, synthetic accounts and a 15-member roster, private local fixture storage, and the built Vite assets. The desktop viewport was 1366 × 960 CSS pixels.

| Steps | Expected result | Actual result | Result |
| --- | --- | --- | --- |
| Sign in as the fixture System Administrator. Search for Alcantara in Area Management. | The admin overview opens. Alcantara is eligible for its first association. | The overview opened, and Alcantara showed **No association** and zero associations. | Pass |
| Open Establish association. Enter the name and acronym, select Alcantara, Cabadiangan and the fixture Field Officer, enter DOLE and `0007-A/26`, then upload and preview the roster. | The selected barangay and officer appear on the preview. The reference keeps its leading zeroes and punctuation, and the roster can be approved. | The preview showed Cabadiangan, Browser Field Officer, DOLE, `0007-A/26`, and 15 members ready for approval. | Pass |
| Attach the fixture PDF and submit the approved roster. Open the resulting association details and download its attachment. | Details show the acronym, location, assigned officer and manually recorded reference. The download returns the original PDF. | Details showed BCG, Alcantara, Cabadiangan, Browser Field Officer, DOLE, and `0007-A/26`. The manual-recording notice appeared. The downloaded PDF matched the fixture byte for byte. | Pass |
| Return to the association register and reopen the association. Edit its reference to CDA and `0012-B/26`, select the fixture PNG, save, and download the file. | The saved agency and number replace the previous values. The same association keeps its assigned officer and the download returns the new PNG. | The reopened record saved CDA and `0012-B/26`, still showed Browser Field Officer, and downloaded a PNG matching the replacement fixture byte for byte. | Pass |
| With the service worker controlling the details page, check Cache Storage for the download URL. Resize to a 390 CSS-pixel viewport. | The private download URL is absent from Cache Storage. The registration section stays visible without page-level horizontal overflow. | The URL was absent. The reference and replacement filename were visible, and the page fit the viewport. | Pass |

The isolated SQLite upgrade also preserved a legacy association and its barangay link with no reference or acronym. Hosted migration and PostgreSQL/PostGIS verification remain separate.
