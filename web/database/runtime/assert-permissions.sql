\set ON_ERROR_STOP on
SELECT :'permission_checksum' = CASE WHEN :'training_writes'::boolean
    THEN '70c42ceca31aa66e22a0613c14226ef86ae62bb449527f7a529ca84d35cb006e'
    ELSE '27140c03d5b89d89063e4fd7aa556a9b8a4a22697e349838b81de7fa33392d34' END AS permissions_ok \gset
\if :permissions_ok
\else
    \warn Unexpected runtime grants, policies, queue, cache prefix or training configuration
    SELECT 1 / 0;
\endif
