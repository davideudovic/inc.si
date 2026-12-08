-- Tabler icons ({icon:name size} placeholders) where they help scanning: contact details, social links, documents.
UPDATE content SET body = REPLACE(REPLACE(REPLACE(body,
    '<li><span>Telefon</span>', '<li><span>{icon:phone 16}Telefon</span>'),
    '<li><span>E-pošta</span>', '<li><span>{icon:mail 16}E-pošta</span>'),
    '<li><span>Naslov</span>', '<li><span>{icon:map-pin 16}Naslov</span>')
 WHERE body LIKE '%class="contact-list"%' AND body NOT LIKE '%{icon:phone 16}Telefon%';

UPDATE templates SET body = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(body,
    'aria-label="Incrementum na LinkedInu">LinkedIn</a>', 'aria-label="Incrementum na LinkedInu">{icon:brand-linkedin 24}</a>'),
    'aria-label="Incrementum na Facebooku">Facebook</a>', 'aria-label="Incrementum na Facebooku">{icon:brand-facebook 24}</a>'),
    'aria-label="Incrementum na Instagramu">Instagram</a>', 'aria-label="Incrementum na Instagramu">{icon:brand-instagram 24}</a>'),
    'aria-label="Incrementum na YouTubu">YouTube</a>', 'aria-label="Incrementum na YouTubu">{icon:brand-youtube 24}</a>'),
    'aria-label="Incrementum na omrežju X">X</a>', 'aria-label="Incrementum na omrežju X">{icon:brand-x 24}</a>'),
    '<li><a href="tel:+38641344973">+386', '<li><a href="tel:+38641344973">{icon:phone 16}+386'),
    '<li><a href="mailto:info@incrementum.si">info@', '<li><a href="mailto:info@incrementum.si">{icon:mail 16}info@'),
    '<li><a href="/#kontakt">Prijava na brezplačen posvet</a>', '<li><a href="/#kontakt">{icon:calendar-event 16}Prijava na brezplačen posvet</a>'),
    '.pdf" target="_blank" rel="noopener">', '.pdf" target="_blank" rel="noopener">{icon:file-type-pdf 16}')
 WHERE tkey = 'footer' AND body NOT LIKE '%{icon:brand-linkedin%';
