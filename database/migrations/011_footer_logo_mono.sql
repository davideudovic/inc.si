-- Footer: use the monochrome logo from the media library instead of the negative (user request 2026-12-02).
UPDATE templates SET body = REPLACE(body,
    '/uploads/2026/12/incrementum-logotip-negativ.png" alt="Incrementum – domov" width="874" height="299"',
    '/uploads/2026/12/incrementum-logotip-monokromatski.png" alt="Incrementum – domov" width="930" height="283"')
 WHERE tkey = 'footer' AND EXISTS (SELECT 1 FROM media WHERE path = '/uploads/2026/12/incrementum-logotip-monokromatski.png');
