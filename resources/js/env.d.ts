/// <reference types="vite/client" />

// App-specific Vite env vars. vite/client provides the base ImportMetaEnv;
// this augmentation (a plain ambient interface, no module block) merges the
// app's variables into it and keeps them strongly typed.
interface ImportMetaEnv {
    readonly VITE_APP_NAME: string;
}
