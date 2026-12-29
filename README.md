<div align="center">
  <img src="public/images/logo-fondo-claro-640x183.webp" alt="FirmaTodo Logo" width="280" />

  # ✍️ FirmaTodo — Suite PDF y Firma Electrónica PAdES

  Plataforma web para edición, conversión, optimización y firma electrónica de documentos PDF con certificados PKCS#12 (`.p12` / `.pfx`).

  ![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)
  ![Symfony](https://img.shields.io/badge/Symfony-8.2-000000?style=for-the-badge&logo=symfony&logoColor=white)
  ![Python](https://img.shields.io/badge/FastAPI-Python%20Worker-009688?style=for-the-badge&logo=fastapi&logoColor=white)
  ![Vite](https://img.shields.io/badge/Vite-8.0-646CFF?style=for-the-badge&logo=vite&logoColor=white)
  ![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&logo=docker&logoColor=white)
</div>

---

## ✨ Características principales

- **🔐 Firma electrónica PAdES:** Firma digital con certificados `.p12` / `.pfx`, sello visual con código QR, nombre del firmante, fecha/hora, ubicación, posicionamiento interactivo (arrastrar y soltar) y soporte opcional para servidor de sellado de tiempo (TSA).
- **📄 Visor y editor interactivo:** Previsualización de páginas con zoom, rotación, eliminación de páginas y edición directa de texto existente en el PDF conservando estilo y color, además de trazos libres y anotaciones.
- **📊 Flujo unificado de resultados:** Tabla de descarga con nombre del archivo, peso y acciones para visualizar o descargar sin descargas automáticas forzadas.
- **🛡️ Endurecimiento de seguridad:** Cabeceras `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options` y `Permissions-Policy`, validación anti-SSRF en URLs/HTML, límites de tamaño y cantidad de archivos, validación MIME real y respuestas de error sin fuga de rutas internas.

---

## 🧰 Herramientas PDF incluidas

| Categoría | Herramientas |
| :--- | :--- |
| 📑 **Organizar** | Unir PDF · Dividir PDF (por rango o páginas en ZIP) · Reordenar páginas · Rotar PDF |
| ⚡ **Optimizar y Seguridad** | Comprimir PDF · Proteger con contraseña · Desbloquear PDF · Reparar PDF · Censurar (Redacción permanente) |
| ✏️ **Editar y Formularios** | Editar texto y anotaciones · Marca de agua (texto o logo PNG/JPG) · Numerar páginas · Recortar PDF · Rellenar y crear formularios |
| 🔄 **Convertir y Avanzado** | Office a PDF · HTML / URL a PDF · PDF a Word / Excel / PowerPoint · PDF a JPG · Imágenes a PDF · PDF/A · OCR buscable · Comparar PDFs |
| ✍️ **Firma Digital** | Firma electrónica PAdES visible o invisible con código QR y registro de auditoría |

---

## 🏗️ Arquitectura y Stack

| Capa | Tecnologías |
| :--- | :--- |
| **Backend Web & API** | PHP 8.4+, Symfony 8.2, Doctrine ORM, FPDI / FPDF |
| **Frontend & UI** | Twig, Stimulus, Turbo, Vite 8, PDF.js, Fabric.js |
| **Worker de Firma y PDF** | Python FastAPI, Uvicorn, pyHanko, PyMuPDF (`fitz`), Pillow, QRCode, `pdf2docx`, `openpyxl`, `python-pptx` |
| **Conversión y CLI** | Gotenberg 8 (LibreOffice + Chromium), `qpdf`, Ghostscript, Poppler (`pdftoppm` / `pdftotext`), Tesseract OCR |
| **Infraestructura** | Docker Compose, Nginx 1.27, PostgreSQL 16, Redis 7 |

---

## 🚀 Instalación y puesta en marcha

### Opción 1: Entorno completo con Docker Compose

```bash
docker compose up -d --build
```

Servicios principales expuestos en `compose.yaml`:
- **Aplicación web (Nginx):** `http://localhost:8080`
- **Worker Python:** `http://localhost:8010`
- **Gotenberg:** `http://localhost:3000`
- **Redis:** `localhost:6379`

### Opción 2: Desarrollo local (Windows / Linux)

1. **Instalar dependencias PHP y Node.js:**
   ```bash
   composer install
   npm install
   npm run build
   ```

2. **Configurar variables de entorno:**
   Copia `.env.example` a `.env` (o `.env.local`) y ajusta `APP_SECRET`, `DATABASE_URL`, `PYTHON_WORKER_URL` y `GOTENBERG_URL` según tu entorno.

3. **Iniciar el worker Python:**
   ```bash
   pip install -r docker/python-worker/requirements.txt
   python -m uvicorn main:app --app-dir docker/python-worker --host 127.0.0.1 --port 8010
   ```

4. **Iniciar servidor Symfony y Vite en desarrollo:**
   ```bash
   symfony serve -d
   npm run dev
   ```

---

## 🧪 Verificación y pruebas

```bash
# Validar contenedor y plantillas Twig
php bin/console lint:container
php bin/console lint:twig templates/

# Compilar assets de producción
npm run build

# Ejecutar suite de pruebas PHPUnit
php bin/phpunit
```

---

## 📁 Estructura del proyecto

```text
├── assets/                 # Controladores Stimulus, estilos CSS y entrada Vite
├── config/                 # Configuración de Symfony 8.2, rutas y paquetes
├── docker/
│   ├── nginx/              # Configuración del servidor Nginx
│   ├── php/                # Imagen PHP-FPM con herramientas CLI PDF
│   └── python-worker/      # Microservicio FastAPI (pyHanko, PyMuPDF, Office)
├── public/                 # Punto de entrada, logos e assets compilados
├── src/
│   ├── Controller/         # ToolController, InvoiceSignController y vistas
│   ├── Entity/             # Entidades Doctrine (auditoría de firmas)
│   ├── EventSubscriber/    # Cabeceras de seguridad HTTP (CSP, XFO, nosniff)
│   └── Service/            # Clientes PDF, Gotenberg, Python worker y validador SSRF
├── templates/              # Plantillas Twig (inicio, espacio de herramientas, parciales)
└── tests/                  # Pruebas funcionales y unitarias PHPUnit
```
