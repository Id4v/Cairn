/*
 * Main JavaScript entry, rendered in base.html.twig through
 * reprise_entry_script_tags('app') / reprise_entry_link_tags('app').
 */
import { startStimulusApp } from '@symfony/reprise/stimulus';
import './styles/app.css';

startStimulusApp();
// To register third-party controllers that are not in controllers.json:
// const app = startStimulusApp();
// app.register('some_controller_name', SomeImportedController);
