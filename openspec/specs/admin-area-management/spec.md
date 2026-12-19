# admin-area-management Specification

## Purpose

System Administrators use the Area workspace to find Cebu municipalities, review their barangays and association activity, and register barangays under existing municipalities.

## Requirements

### Requirement: Default municipality scope

Area Management SHALL open with **With Barangays** selected and show only Cebu municipalities with at least one saved barangay. **All Municipalities** SHALL also include existing Cebu municipalities with zero barangays.

#### Scenario: Open the default list

- **GIVEN** one Cebu municipality has a saved barangay and another has none
- **WHEN** an active System Administrator opens Area Management without filters
- **THEN** With Barangays is selected, the first municipality appears, and the second is excluded.

#### Scenario: Include municipalities without barangays

- **WHEN** the administrator selects All Municipalities
- **THEN** an existing Cebu municipality with no barangays appears with a barangay count of zero and a link to its detail.

### Requirement: Municipality search and pagination

Area Management SHALL search municipality and barangay names case-insensitively within the selected municipality scope and project-activity filter. It SHALL display the filtered result total and preserve the search and selected filters across pages.

#### Scenario: Search within the selected scope

- **GIVEN** a seeded Cebu municipality without barangays matches the entered name
- **WHEN** the administrator searches under With Barangays
- **THEN** the municipality is excluded.
- **WHEN** the administrator repeats the search under All Municipalities
- **THEN** the municipality is included in the results.

#### Scenario: Navigate filtered results

- **GIVEN** the search and selected filters match more municipalities than fit on one page
- **WHEN** the administrator opens the next page
- **THEN** the same search and filters stay selected and the displayed total covers all matching municipalities.

### Requirement: Current association counts

Area Management and Municipality Detail SHALL show the number of distinct unarchived associations linked through saved barangays in the municipality. Municipality Detail SHALL also show each listed barangay's unarchived association count.

#### Scenario: Count associations independently of their projects

- **GIVEN** one barangay has a current association with two projects and one archived association, and another barangay in the same municipality has one current association without projects
- **WHEN** the administrator views the list and the municipality detail
- **THEN** the municipality count is two and each barangay count is one, including when the barangays are displayed on different pages.

### Requirement: Derived project activity status

Area Management and Municipality Detail SHALL derive the same project activity label from saved records. **Active** means a current association has an unarchived Ongoing, Not Started, or Suspended project. **Inactive** means at least one current association exists without any qualifying project in the municipality. **No Association** means zero current associations. The activity filter SHALL use these same rules independently of the municipality's administrative coverage flag.

#### Scenario: A project qualifies as open for monitoring

- **GIVEN** a municipality has a current association with an unarchived project in Ongoing, Not Started, or Suspended status
- **WHEN** the administrator views the municipality
- **THEN** its project activity is Active and it appears under the Active filter regardless of the administrative coverage flag.

#### Scenario: A current association has no qualifying project

- **GIVEN** a municipality has current associations and their projects, if any, are all completed or archived
- **WHEN** the administrator views the municipality
- **THEN** its project activity is Inactive and it appears under the Inactive filter.

#### Scenario: Only archived associations exist

- **GIVEN** a municipality has only archived associations, including one with an Ongoing project
- **WHEN** the administrator views the municipality
- **THEN** the association count is zero, its activity is No Association, and it appears under that filter.

#### Scenario: Project status changes

- **GIVEN** a current association's Ongoing project is the only qualifying project in its municipality
- **WHEN** the project is saved as Completed and the administrator reloads the list or detail
- **THEN** the municipality shows Inactive with the same association count.

### Requirement: Add a barangay under an existing Cebu municipality

The workspace SHALL offer Add Barangay from the list and Municipality Detail, including detail for a seeded Cebu municipality with zero barangays. The form SHALL preselect the municipality when opened from detail. A valid submission SHALL save the barangay under the selected Cebu municipality, preserve all ten PSGC digits, and return to its detail with confirmation.

#### Scenario: Add the first barangay

- **GIVEN** an active System Administrator opens Add Barangay from the detail of a seeded Cebu municipality with zero barangays
- **WHEN** the administrator submits the preselected municipality with a valid official name and a unique ten-digit PSGC code starting with zero
- **THEN** exactly one barangay is saved with that municipality and the exact submitted code.
- **AND** Municipality Detail shows the new barangay and success feedback, and the municipality appears under With Barangays with zero associations and the No Association label until a current association is registered.

### Requirement: Barangay submission validation

Barangay creation SHALL require an existing Cebu municipality, a nonempty official name of at most 255 characters, and a ten-digit PSGC code submitted as text. The system SHALL enforce PSGC uniqueness across all barangays.

#### Scenario: Invalid form submission

- **WHEN** an active System Administrator submits a missing or invalid name, a malformed PSGC code, or a nonexistent or non-Cebu municipality
- **THEN** the relevant fields show validation errors and no barangay is created.

#### Scenario: Duplicate PSGC submission

- **GIVEN** a barangay already uses the submitted PSGC code
- **WHEN** an active System Administrator submits that code, including with a different name or Cebu municipality
- **THEN** the PSGC field shows a duplicate error and the original barangay is unchanged.

### Requirement: System Administrator access

The server SHALL restrict Area Management, Municipality Detail, and both barangay creation requests to authenticated, active System Administrators. The web submission SHALL require valid CSRF protection.

#### Scenario: Guest requests a protected Area route

- **WHEN** a guest directly requests the list, detail, add form, or barangay submission with otherwise valid fields
- **THEN** the server redirects to sign-in and no barangay is created.

#### Scenario: Signed-in user lacks administrator access

- **WHEN** a Field Officer, a non-staff user, or an inactive System Administrator directly requests the list, detail, add form, or barangay submission with otherwise valid fields
- **THEN** the server returns 403 and no barangay is created.

#### Scenario: Barangay submission lacks a valid CSRF token

- **WHEN** an active System Administrator submits otherwise valid barangay fields without a valid CSRF token
- **THEN** the server rejects the submission and no barangay is created.

