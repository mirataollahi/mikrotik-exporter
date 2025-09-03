# PHP Mikrotik Exporter

**High-Performance Mikrotik Metrics Exporter Powered by PHP & Swoole**

![PHP](https://img.shields.io/badge/PHP-8.2-blue?logo=php)
![Swoole](https://img.shields.io/badge/Swoole-5.3-orange?logo=swoole)

---

## Overview

PHP Mikrotik Exporter is a lightweight, high-performance exporter for Mikrotik devices,
built with **PHP** and **Swoole HTTP server**.

It allows you to **collect, expose, and monitor real-time metrics and
statistics** from your Mikrotik routers efficiently, making it ideal for
integration with monitoring tools like Prometheus or Grafana.

Key features:

- Lightning-fast HTTP server using **Swoole**.
- Supports **real-time Mikrotik metrics** via RouterOS API.
- Highly configurable via **environment variables** or `.env` file.
- Type-safe and extensible **configuration system**.
- Supports **multi-environment setup** (development, production, etc.).
- Designed for **low latency and high concurrency**.

---

## Features

- **High Performance**: Built on Swoole HTTP server for asynchronous, non-blocking I/O.
- **Flexible Configuration**: Read configs from `.env` or system environment variables.
- **Automatic Type Casting**: Environment variables automatically cast to int, bool, float, array, or string.
- **Modern PHP**: Uses strict typing, PSR-12 coding standards, and reflection-based config loading.

---

## Installation

### Requirements

- PHP 8.2+
- Swoole 5.1+
- Composer
- Mikrotik RouterOS API access



## Setup & Installation

Follow these steps to get started:

### 1. Clone the repository

```bash
git clone https://github.com/yourusername/php-mikrotik-exporter.git
cd php-mikrotik-exporter
```


### 2. Install dependencies

Use Composer to install required packages:

```bash
composer install
```


### 3. Create and configure .env file

Create a `.env` file in the project root with the following content:

```bash
MODE=PRODUCTION

SERVER_HOST=0.0.0.0
SERVER_PORT=9022
SERVER_PROCESS_COUNT=2

MIKROTIK_HOST=192.168.88.1
MIKROTIK_PORT=8728
MIKROTIK_USERNAME=admin
MIKROTIK_PASSWORD=admin
```



### 4. Run the exporter

Start the Swoole HTTP server with:

```bash
php server.php
```


## Accessing Metrics

Once running, you can access the metrics via your browser or monitoring tools:

```bash
curl http://<SERVER_HOST>:<SERVER_PORT>/metrics
```


## Env configs

| Variable               | Default Value                     | Description                                |
|------------------------|----------------------------------|--------------------------------------------|
| `MODE`                 | `PRODUCTION`                     | Application running mode (`PRODUCTION` or `DEVELOPMENT`) |
| `SERVER_HOST`          | `0.0.0.0`                        | The host IP address where the Swoole HTTP server binds |
| `SERVER_PORT`          | `9022`                            | The port number where the Swoole HTTP server listens |
| `SERVER_PROCESS_COUNT` | `2`                               | Number of Swoole worker processes to run |
| `MIKROTIK_HOST`        | `192.168.88.1`                   | Mikrotik router IP address or hostname |
| `MIKROTIK_PORT`        | `8728`                            | Mikrotik router API port number |
| `MIKROTIK_USERNAME`    | `admin`                           | Username for Mikrotik router authentication |
| `MIKROTIK_PASSWORD`    | `"v3640114r@wp+81Q7F+k3QY12!tUJ4rm2"` | Password for Mikrotik router authentication |
