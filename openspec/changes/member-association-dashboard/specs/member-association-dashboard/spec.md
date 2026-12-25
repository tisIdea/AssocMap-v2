## ADDED Requirements

### Requirement: Current association dashboard
The system SHALL display only the verified member's current eligible association, counts, current positions and authorized links.

#### Scenario: Current account
- **GIVEN** a current president, vice president, secretary, treasurer or member
- **WHEN** opening My Association
- **THEN** show the association, location, date, position, current roster count, visible ongoing and completed counts, three project previews at most, current officers and role-specific actions

#### Scenario: Upcoming activities
- **WHEN** scheduled meetings and trainings exist
- **THEN** count future scheduled activities and show the next three in Manila time without cancelled or completed entries

#### Scenario: Missing or unauthorized scope
- **WHEN** the membership is unavailable, archived, conflicting or outside the requested association
- **THEN** omit protected data and deny direct access to unrelated records

### Requirement: Intake and private roster
The system SHALL preserve president-only intake and limit roster disclosure to names and positions.

#### Scenario: Intake change
- **WHEN** a current president confirms closing applications
- **THEN** stop new intake while retaining existing applications and deny changes by other roles or former presidents

#### Scenario: Roster filters
- **WHEN** searching by name and filtering by current position
- **THEN** paginate matching current members without disclosing contact details, identity numbers or birth dates
