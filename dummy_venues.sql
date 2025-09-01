-- OPTIONAL: pick your DB
-- USE your_database;

DELIMITER //

DROP PROCEDURE IF EXISTS seed_venues //
CREATE PROCEDURE seed_venues(IN how_many INT)
BEGIN
    DECLARE i INT DEFAULT 0;

    WHILE i < how_many DO
        INSERT INTO venues (venue_name, city, state, enabled)
        VALUES (
            -- gibberish-ish venue name + a type
            CONCAT(
                'The ',
                UPPER(SUBSTRING(MD5(RAND()), 1, 1)),
                LOWER(SUBSTRING(MD5(RAND()), 2, 7)),
                ' ',
                ELT(1 + FLOOR(RAND() * 6), 'Hall', 'Theater', 'Arena', 'Pavilion', 'Club', 'Center')
            ),
            -- gibberish city
            CONCAT(
                UPPER(SUBSTRING(MD5(RAND()), 1, 1)),
                LOWER(SUBSTRING(MD5(RAND()), 2, 7))
            ),
            -- random US state code
            ELT(
                1 + FLOOR(RAND() * 50),
                'AL','AK','AZ','AR','CA','CO','CT','DE','FL','GA',
                'HI','ID','IL','IN','IA','KS','KY','LA','ME','MD',
                'MA','MI','MN','MS','MO','MT','NE','NV','NH','NJ',
                'NM','NY','NC','ND','OH','OK','OR','PA','RI','SC',
                'SD','TN','TX','UT','VT','VA','WA','WV','WI','WY'
            ),
            1
        );

        SET i = i + 1;
    END WHILE;
END //
DELIMITER ;

-- Run it:
CALL seed_venues(1000);
