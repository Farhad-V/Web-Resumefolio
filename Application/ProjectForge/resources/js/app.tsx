import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import ThemeSwitch from './components/ThemeSwitch';

createInertiaApp({ withApp: app => <><ThemeSwitch />{app}</> });
