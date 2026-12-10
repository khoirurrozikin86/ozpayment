import React from 'react';
import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import Cashier from './Pages/Cashier';
import '../css/cashier.css';

createInertiaApp({
    resolve: () => Cashier,
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
