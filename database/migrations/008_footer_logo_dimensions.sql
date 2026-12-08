-- Footer negative logo now derived from the official logo PNG (930 × 283).
UPDATE templates SET body = REPLACE(body, 'width="874" height="299"', 'width="930" height="283"') WHERE tkey = 'footer'
