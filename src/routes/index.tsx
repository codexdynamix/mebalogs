import { createFileRoute } from "@tanstack/react-router";
import { useEffect } from "react";
import { CLINIC_SHELL } from "@/clinic-shell";

export const Route = createFileRoute("/")({ component: Home });

function Home() {
  useEffect(() => {
    if (document.getElementById("meba-clinic-script")) return;
    const script = document.createElement("script");
    script.id = "meba-clinic-script";
    script.src = "/clinic/app.js";
    document.body.appendChild(script);
  }, []);

  return <div className="clinic-host" dangerouslySetInnerHTML={{ __html: CLINIC_SHELL }} />;
}
