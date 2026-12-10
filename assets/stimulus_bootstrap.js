import { startStimulusApp } from '@symfony/stimulus-bundle';
import CatalogController from './controllers/catalog_controller.js';
import AsyncFormController from './controllers/async_form_controller.js';
import DashboardRefreshController from './controllers/dashboard_refresh_controller.js';
import CookieConsentController from './controllers/cookie_consent_controller.js';
import SortTableController from './controllers/sort_table_controller.js';
import InteractiveMapController from './controllers/interactive_map_controller.js';
import RequestSubmissionController from './controllers/request_submission_controller.js';
import AgentRequestSubmissionController from './controllers/agent_request_submission_controller.js';
import ExternalRegistrationController from './controllers/external_registration_controller.js';
import PublicFormController from './controllers/public_form_controller.js';
import LocalCaptchaController from './controllers/local_captcha_controller.js';
import SubmissionProtectionController from './controllers/submission_protection_controller.js';

const app = startStimulusApp();

app.register('catalog', CatalogController);
app.register('async-form', AsyncFormController);
app.register('dashboard-refresh', DashboardRefreshController);
app.register('cookie-consent', CookieConsentController);
app.register('sort-table', SortTableController);
app.register('interactive-map', InteractiveMapController);
app.register('request-submission', RequestSubmissionController);
app.register('agent-request-submission', AgentRequestSubmissionController);
app.register('external-registration', ExternalRegistrationController);
app.register('public-form', PublicFormController);
app.register('local-captcha', LocalCaptchaController);
app.register('submission-protection', SubmissionProtectionController);
