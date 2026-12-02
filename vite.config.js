import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
export default defineConfig({
    plugins:[laravel({input:['resources/css/app.css','resources/css/admin.css','resources/css/short-editor.css','resources/js/app.js','resources/js/filepond.js','resources/js/short-editor.js'],refresh:true})],
});