-- Footer: keep the ORIGINAL negative logo cropped from the CGP PDF (874 × 299); negative logo is not to be changed.
UPDATE templates SET body = REPLACE(body, 'logo-incrementum-negative.png" alt="Incrementum – domov" width="930" height="283"', 'logo-incrementum-negative.png" alt="Incrementum – domov" width="874" height="299"') WHERE tkey = 'footer'
