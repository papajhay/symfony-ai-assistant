// register any custom, 3rd party controllers here
// app.register('some_controller_name', SomeImportedController);
import { startStimulusApp } from '@symfony/stimulus-bundle';
import ChatController from './controllers/chat_controller.js';

const app = startStimulusApp();
app.register('chat', ChatController);
