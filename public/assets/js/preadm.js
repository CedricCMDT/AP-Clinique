document.addEventListener('DOMContentLoaded', function () {
    const cb = document.querySelector('input[name="same_contact_conf"]');
    if (!cb) return; // on n'est pas sur l'étape 2 → rien à faire

    const fieldMap = [
        ['nomcontact',           'nomconf'],
        ['prenomcontact',        'prenomconf'],
        ['telephonecontact',     'telephoneconf'],
        ['numadresse_contact',   'numadresse_persconf'],
        ['rueadresse_contact',   'rueadresse_persconf'],
        ['villeadresse_contact', 'villeadresse_persconf'],
        ['cpadresse_contact',    'cpadresse_persconf'],
    ];

    function syncFields() {
        const checked = cb.checked;

        fieldMap.forEach(([srcName, dstName]) => {
            const src = document.querySelector(`[name="${srcName}"]`);
            const dst = document.querySelector(`[name="${dstName}"]`);
            if (!src || !dst) return;

            if (checked) {
                dst.value = src.value;
                dst.readOnly = true;
                dst.classList.add('readonly-linked');
            } else {
                dst.readOnly = false;
                dst.classList.remove('readonly-linked');
            }
        });
    }

    // Quand on coche/décoche la case
    cb.addEventListener('change', syncFields);

    // Quand on modifie la personne à prévenir, on met à jour la personne de confiance si lié
    fieldMap.forEach(([srcName]) => {
        const src = document.querySelector(`[name="${srcName}"]`);
        if (!src) return;
        src.addEventListener('input', () => {
            if (cb.checked) {
                syncFields();
            }
        });
    });

    // Init au chargement (utile en mode édition)
    syncFields();
});
