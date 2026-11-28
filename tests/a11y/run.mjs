/*
 * Automated accessibility audit (axe-core, WCAG 2.2 A/AA): `composer a11y`, part of `composer qa`.
 *
 * Builds the assets into var/a11y/build, loads fixtures in the test database, serves the app
 * in the test environment with PHP's built-in server, then audits every scenario below in the
 * light and dark themes. Any violation (contrast, labels, ARIA...) fails the run.
 */
import { execFileSync, spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const ROOT = fileURLToPath(new URL('../..', import.meta.url));
const PORT = Number(process.env.A11Y_PORT ?? 8765);
const BASE_URL = `http://127.0.0.1:${PORT}`;
const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const SCHEMES = ['light', 'dark'];

const login = async (page, { email, password }) => {
    await page.goto(`${BASE_URL}/login`);
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Mot de passe').fill(password);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await page.waitForURL(`${BASE_URL}/`);
};

/** Each scenario prepares a page state; `admin: true` logs in first. */
const scenarios = (fixtures) => [
    { name: 'Connexion', run: (page) => page.goto(`${BASE_URL}/login`) },
    {
        name: 'Connexion (erreur)',
        run: async (page) => {
            await page.goto(`${BASE_URL}/login`);
            await page.getByLabel('Email').fill('inconnu@a11y.test');
            await page.getByLabel('Mot de passe').fill('mauvais-mot-de-passe');
            await page.getByRole('button', { name: 'Se connecter' }).click();
            await page.locator('[data-test="login-error"]').waitFor();
        },
    },
    { name: 'Invitation', run: (page) => page.goto(`${BASE_URL}/invitation/${fixtures.invitationToken}`) },
    {
        name: 'Invitation (erreur)',
        run: async (page) => {
            await page.goto(`${BASE_URL}/invitation/${fixtures.invitationToken}`);
            await page.getByLabel('Mot de passe', { exact: true }).fill('password');
            await page.getByLabel('Confirme le mot de passe').fill('autre');
            await page.getByRole('button', { name: 'Enregistrer et me connecter' }).click();
            await page.locator('#set_password_plainPassword_first_errors').waitFor();
        },
    },
    { name: 'Invitation (lien invalide)', run: (page) => page.goto(`${BASE_URL}/invitation/${'0'.repeat(64)}`) },
    { name: 'Accueil', admin: true, run: (page) => page.goto(`${BASE_URL}/`) },
    {
        name: 'Accueil (menu replié)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/`);
            await page.getByRole('button', { name: 'Replier le menu' }).click();
        },
    },
    {
        name: 'Accueil (mobile, menu ouvert)',
        admin: true,
        mobile: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/`);
            await page.getByRole('button', { name: 'Déplier le menu' }).click();
        },
    },
    { name: 'Utilisateurs', admin: true, run: (page) => page.goto(`${BASE_URL}/admin/utilisateurs`) },
    {
        name: 'Utilisateurs (modale invitation, erreur)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/admin/utilisateurs`);
            await page.getByRole('button', { name: 'Inviter', exact: true }).click();
            const dialog = page.getByRole('dialog', { name: 'Inviter un utilisateur' });
            await dialog.getByLabel('Email').fill('pas-un-email');
            await dialog.getByRole('button', { name: 'Envoyer l’invitation' }).click();
            await page.locator('#invite_user_email_errors').waitFor();
        },
    },
    { name: 'Clients', admin: true, run: (page) => page.goto(`${BASE_URL}/clients?archived=1`) },
    {
        name: 'Clients (aucun résultat)',
        admin: true,
        run: (page) => page.goto(`${BASE_URL}/clients?q=introuvable`),
    },
    {
        name: 'Clients (modale création, erreur)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients`);
            await page.getByRole('button', { name: 'Ajouter un client' }).first().click();
            const dialog = page.getByRole('dialog', { name: 'Ajouter un client' });
            await dialog.getByRole('button', { name: 'Créer le client' }).click();
            await page.locator('#new_client_name_errors').waitFor();
        },
    },
    { name: 'Fiche client', admin: true, run: (page) => page.goto(`${BASE_URL}/clients/${fixtures.clientId}`) },
    {
        name: 'Fiche client (archivé, vide)',
        admin: true,
        run: (page) => page.goto(`${BASE_URL}/clients/${fixtures.archivedClientId}`),
    },
    {
        name: 'Fiche client (modale suppression)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}`);
            await page.getByRole('button', { name: 'Supprimer', exact: true }).click();
            await page.getByRole('dialog').waitFor();
        },
    },
    {
        name: 'Fiche client (modale suppression contact)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}`);
            await page.getByRole('button', { name: 'Supprimer Jeanne Martin' }).click();
            await page.getByRole('dialog').waitFor();
        },
    },
    {
        name: 'Ajout contact (deux numéros)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}/contacts/nouveau`);
            await page.getByRole('button', { name: 'Ajouter un numéro' }).click();
        },
    },
    {
        name: 'Modification contact (erreurs)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}/contacts/${fixtures.contactId}/modifier`);
            await page.getByLabel('Nom', { exact: true }).fill('');
            await page.getByLabel('Numéro').first().fill('appelle-moi');
            await page.getByRole('button', { name: 'Enregistrer' }).click();
            await page.locator('#contact_lastName_errors').waitFor();
        },
    },
    {
        name: 'Modification client (erreurs)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}/modifier`);
            await page.getByLabel('Nom').fill('');
            await page.getByLabel('Email').fill('pas-un-email');
            await page.getByRole('button', { name: 'Enregistrer' }).click();
            await page.locator('#client_name_errors').waitFor();
        },
    },
    {
        name: 'Fiche client (suppression impossible, projets)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}`);
            await page.getByRole('button', { name: 'Supprimer', exact: true }).click();
            await page.locator('[data-test="client-delete-blocked"]').waitFor();
        },
    },
    {
        name: 'Fiche client (modale création projet)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/clients/${fixtures.clientId}`);
            await page.getByRole('button', { name: 'Ajouter un projet' }).click();
            await page.getByRole('dialog', { name: 'Ajouter un projet' }).waitFor();
        },
    },
    { name: 'Projets', admin: true, run: (page) => page.goto(`${BASE_URL}/projets?archived=1`) },
    { name: 'Projets (aucun résultat)', admin: true, run: (page) => page.goto(`${BASE_URL}/projets?q=introuvable`) },
    {
        name: 'Projets (modale création, erreur)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets`);
            await page.getByRole('button', { name: 'Ajouter un projet' }).first().click();
            const dialog = page.getByRole('dialog', { name: 'Ajouter un projet' });
            await dialog.getByRole('button', { name: 'Créer le projet' }).click();
            await page.locator('#new_project_name_errors').waitFor();
        },
    },
    { name: 'Fiche projet', admin: true, run: (page) => page.goto(`${BASE_URL}/projets/${fixtures.projectId}`) },
    {
        name: 'Fiche projet (archivé, vide)',
        admin: true,
        run: (page) => page.goto(`${BASE_URL}/projets/${fixtures.archivedProjectId}`),
    },
    {
        name: 'Fiche projet (note vide, erreur)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}`);
            await page.getByRole('button', { name: 'Ajouter la note' }).click();
            await page.locator('#project_note_content_errors').waitFor();
        },
    },
    {
        name: 'Fiche projet (éditeur de note, mise en forme)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}`);
            // The editor replaces the <textarea> once its (lazy) controller is loaded
            await page.locator('.ProseMirror[role="textbox"]').click();
            await page.getByRole('button', { name: 'Liste à puces' }).click();
            await page.keyboard.type('Premier point');
            await page.getByRole('button', { name: 'Gras' }).click();
            await page.keyboard.type(' important');
            await page.locator('.ProseMirror ul strong').waitFor();
        },
    },
    {
        name: 'Fiche projet (modale suppression)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}`);
            await page.getByRole('button', { name: 'Supprimer', exact: true }).click();
            await page.getByRole('dialog').waitFor();
        },
    },
    {
        name: 'Fiche projet (modale suppression note)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}`);
            await page
                .getByRole('button', { name: /^Supprimer la note «/ })
                .first()
                .click();
            await page.getByRole('dialog').waitFor();
        },
    },
    {
        name: 'Modification projet (erreur)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}/modifier`);
            await page.getByLabel('Nom').fill('');
            await page.getByRole('button', { name: 'Enregistrer' }).click();
            await page.locator('#project_name_errors').waitFor();
        },
    },
    {
        name: 'Fiche projet (tags, suggestions ouvertes)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}`);
            await page.locator('#project_tags_tags-ts-control').fill('main');
            await page.locator('.ts-dropdown .option').first().waitFor();
        },
    },
    {
        name: 'Fiche projet (tags, création)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}`);
            await page.locator('#project_tags_tags-ts-control').fill('Nouveau tag');
            await page.locator('.ts-dropdown .create').waitFor();
        },
    },
    {
        name: 'Projets (filtre par tag)',
        admin: true,
        run: (page) => page.goto(`${BASE_URL}/projets?tag=${fixtures.tagId}`),
    },
    {
        name: 'Nouveau contact depuis un projet',
        admin: true,
        run: (page) => page.goto(`${BASE_URL}/projets/${fixtures.projectId}/contacts/nouveau`),
    },
    {
        name: 'Modification note (erreur)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/projets/${fixtures.projectId}/notes/${fixtures.noteId}/modifier`);
            await page.locator('.ProseMirror').fill('');
            await page.getByRole('button', { name: 'Enregistrer' }).click();
            await page.locator('#project_note_content_errors').waitFor();
        },
    },
    {
        name: 'Utilisateurs (modale suppression)',
        admin: true,
        run: async (page) => {
            await page.goto(`${BASE_URL}/admin/utilisateurs`);
            await page.getByRole('button', { name: 'Supprimer le compte de membre@a11y.test' }).click();
            await page.getByRole('dialog').waitFor();
        },
    },
];

const waitForServer = async () => {
    for (let attempt = 0; attempt < 50; attempt++) {
        try {
            const response = await fetch(`${BASE_URL}/login`);
            if (response.ok) {
                return;
            }
        } catch {
            // not listening yet
        }
        await new Promise((resolve) => setTimeout(resolve, 200));
    }
    throw new Error(`The audit server did not start on ${BASE_URL}`);
};

const formatViolation = (violation) =>
    [
        `  [${violation.impact}] ${violation.id}: ${violation.help}`,
        `    ${violation.helpUrl}`,
        ...violation.nodes.map(
            (node) => `    - ${node.target.join(' ')}\n      ${node.failureSummary?.split('\n').join('\n      ')}`,
        ),
    ].join('\n');

execFileSync('npx', ['vite', 'build', '--emptyOutDir', '--logLevel', 'warn'], {
    cwd: ROOT,
    stdio: 'inherit',
    env: { ...process.env, REPRISE_OUTPUT_PATH: 'var/a11y/build' },
});
const fixtures = JSON.parse(execFileSync('php', ['tests/a11y/fixtures.php'], { cwd: ROOT }).toString());

const server = spawn(
    'php',
    ['-d', 'variables_order=EGPCS', '-S', `127.0.0.1:${PORT}`, '-t', 'public', 'tests/a11y/router.php'],
    {
        cwd: ROOT,
        stdio: 'ignore',
        env: { ...process.env, APP_ENV: 'test', APP_DEBUG: '0' },
    },
);

let failures = 0;
const browser = await chromium.launch();

try {
    await waitForServer();

    for (const colorScheme of SCHEMES) {
        for (const scenario of scenarios(fixtures)) {
            const context = await browser.newContext({
                colorScheme,
                reducedMotion: 'reduce',
                ...(scenario.mobile ? { viewport: { width: 375, height: 812 } } : {}),
            });
            const page = await context.newPage();

            const label = `${scenario.name} [${colorScheme === 'light' ? 'clair' : 'sombre'}]`;

            let violations;
            try {
                if (scenario.admin) {
                    await login(page, fixtures.admin);
                }
                await scenario.run(page);
                // Without the built CSS every page is black on white and would pass the contrast checks
                const background = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
                if (background === 'rgba(0, 0, 0, 0)') {
                    throw new Error('Les styles de l’application ne sont pas chargés (build manquant ?).');
                }
                ({ violations } = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze());
            } catch (error) {
                failures++;
                console.log(
                    `✗ ${label}: le scénario a échoué avant l’audit\n  ${error.message.split('\n').slice(0, 14).join('\n  ')}`,
                );
                await context.close();
                continue;
            }

            if (violations.length === 0) {
                console.log(`✓ ${label}`);
            } else {
                failures += violations.length;
                console.log(`✗ ${label}\n${violations.map(formatViolation).join('\n')}`);
            }

            await context.close();
        }
    }
} finally {
    await browser.close();
    server.kill();
}

if (failures > 0) {
    console.error(`\n${failures} violation(s) d'accessibilité.`);
    process.exit(1);
}

console.log('\nAucune violation d’accessibilité (WCAG 2.2 A/AA).');
