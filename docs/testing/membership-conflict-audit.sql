-- Run with psql -X -v ON_ERROR_STOP=1 on the separately verified target.
-- Use a role authorized to see the entire roster. Row security must not hide conflicts.
BEGIN TRANSACTION READ ONLY;
SET LOCAL row_security = off;

WITH roster AS (
    SELECT id, association_id, user_id, identity_key, birth_date,
           lower(trim(fishr_number) COLLATE "C") AS fishr,
           lower(trim(rsbsa_number) COLLATE "C") AS rsbsa,
           lower(trim(first_name)) || '|' || lower(trim(last_name)) AS roster_name,
           daterange(joined_on, ended_on, '[)') AS effective_period
    FROM assocmap.memberships
), pair_evidence AS (
    SELECT a.association_id <> b.association_id AS cross_association,
           (a.effective_period * b.effective_period) @> (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Manila')::date AS current_overlap,
           COALESCE(a.user_id = b.user_id, false) AS same_user,
           COALESCE(a.fishr = b.fishr, false) AS same_fishr,
           COALESCE(a.rsbsa = b.rsbsa, false) AS same_rsbsa,
           COALESCE(a.identity_key = b.identity_key AND a.birth_date = b.birth_date, false) AS same_identity,
           (COALESCE(a.identity_key = b.identity_key, false) OR a.roster_name = b.roster_name)
               AND (a.birth_date IS NULL OR b.birth_date IS NULL OR a.birth_date = b.birth_date) AS similar_identity
    FROM roster a
    JOIN roster b ON a.id < b.id AND a.effective_period && b.effective_period
       AND (a.user_id = b.user_id OR a.fishr = b.fishr OR a.rsbsa = b.rsbsa
           OR a.identity_key = b.identity_key OR a.roster_name = b.roster_name)
), pairs AS (
    SELECT *, same_user OR same_fishr OR same_rsbsa OR same_identity AS confirmed
    FROM pair_evidence
)
SELECT count(*) FILTER (WHERE confirmed AND cross_association) AS confirmed_cross_association_pairs,
       count(*) FILTER (WHERE confirmed AND NOT cross_association) AS confirmed_same_association_pairs,
       count(*) FILTER (WHERE confirmed AND current_overlap) AS confirmed_current_pairs,
       count(*) FILTER (WHERE same_user) AS user_id_pairs,
       count(*) FILTER (WHERE same_fishr) AS fishr_pairs,
       count(*) FILTER (WHERE same_rsbsa) AS rsbsa_pairs,
       count(*) FILTER (WHERE same_identity) AS canonical_identity_and_birth_date_pairs,
       count(*) FILTER (WHERE similar_identity AND NOT confirmed) AS ambiguous_name_pairs,
       (SELECT count(*) FROM roster WHERE birth_date IS NOT NULL AND identity_key IS NULL) AS missing_canonical_keys
FROM pairs;

ROLLBACK;
