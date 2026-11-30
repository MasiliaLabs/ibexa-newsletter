const path = require('path');

module.exports = (Encore) => {
    Encore.addEntry('ibexa-admin-ui-masilia-newsletter-react-js', [
        path.resolve(__dirname, '../public/admin/newsletter/index.tsx'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-newsletter-react-css', [
        path.resolve(__dirname, '../public/admin/newsletter/styles/newsletter.scss'),
    ]);
};
