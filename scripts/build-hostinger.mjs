import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { CLINIC_SHELL } from "../src/clinic-shell.ts";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, "..");
const hostingerPublicDir = path.join(rootDir, "hostinger", "public_html");

const targets = {
  clinicDir: path.join(hostingerPublicDir, "clinic"),
  assetsDir: path.join(hostingerPublicDir, "assets"),
  includesDir: path.join(hostingerPublicDir, "includes"),
  uploadsDir: path.join(hostingerPublicDir, "storage", "uploads"),
};

for (const dir of Object.values(targets)) {
  fs.mkdirSync(dir, { recursive: true });
}

fs.copyFileSync(
  path.join(rootDir, "public", "clinic", "app.js"),
  path.join(targets.clinicDir, "app.js"),
);
fs.copyFileSync(
  path.join(rootDir, "public", "favicon.svg"),
  path.join(hostingerPublicDir, "favicon.svg"),
);

for (const cssFile of ["clinic.css", "ios.css", "responsive.css"]) {
  fs.copyFileSync(
    path.join(rootDir, "src", cssFile),
    path.join(targets.assetsDir, cssFile),
  );
}

fs.writeFileSync(
  path.join(targets.includesDir, "clinic-shell.html"),
  `${CLINIC_SHELL.trim()}\n`,
  "utf8",
);

console.log("[build-hostinger] Synced Hostinger PHP+MySQL package into hostinger/public_html/");
