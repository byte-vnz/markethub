const fs = require('fs');
for (const [source, target] of [['node_modules/chart.js/dist/chart.umd.js','chart.js'],['node_modules/sweetalert2/dist/sweetalert2.all.min.js','sweetalert2.js']]) fs.copyFileSync(source, 'public/assets/'+target);
fs.copyFileSync('resources/js/app.js','public/assets/app.js');
fs.copyFileSync('resources/js/record-actions.js','public/assets/record-actions.js');

fs.copyFileSync('resources/js/tenant-registration.js','public/assets/tenant-registration.js');
fs.copyFileSync('resources/js/assignment-rates.js','public/assets/assignment-rates.js');
fs.copyFileSync('resources/js/stall-assignment.js','public/assets/stall-assignment.js');
fs.copyFileSync('resources/js/direct-billing.js','public/assets/direct-billing.js');
fs.copyFileSync('resources/js/stall-rental-preview.js','public/assets/stall-rental-preview.js');
fs.copyFileSync('resources/js/rental-overrides.js','public/assets/rental-overrides.js');
fs.copyFileSync('resources/js/contract-working-copy.js','public/assets/contract-working-copy.js');
