# CityMotos Plugin

Plugin personalizado desarrollado para CityMotos con el objetivo de acelerar la atención en mostrador mediante búsqueda rápida de productos
y operaciones de mostrador en CityMotos.

## Problema

En CityMotos, un local de repuestos para motos, los vendedores necesitan localizar productos rápidamente utilizando:
- SKU
- Código de barras
- Nombre del producto

El flujo estándar de WooCommerce resulta lento para operaciones de mostrador donde se atienden clientes en tiempo real.

## Solución

Este plugin agrega herramientas personalizadas sobre WooCommerce para:

- Búsqueda por SKU
- Búsqueda por código de barras
- Sugerencias AJAX
- Punto de venta (POS)
- Actualización automática de stock.
- Creación rápida de pedidos

## Características y Funcionalidades

### POS para mostrador (Punto de venta)

-Agregar productos.
-Modificar cantidades.
-Confirmar ventas.
-Actualizar stock automáticamente.

### Buscador inteligente (Smart Search)

- Búsqueda por SKU
- Búsqueda por código de barras
- Sugerencias AJAX (Mientras el usuario escribe, el sistema muestra coincidencias relevantes sin recargar la página.)


## Tecnologías

- PHP
- WordPress
- WooCommerce
- AJAX
- JavaScript
- HTML
- CSS

## Arquitectura
El plugin se encuentra organizado en módulos independientes:

-class-smart-search-sku-and-barcode.php
Responsable de las búsquedas exactas por SKU y Código de barras

class-smart-search-suggestions.php
Gestiona las sugerencias dinámicas mediante AJAX.

class-point-of-sale.php
Implementa la lógica del sistema de venta rápida (POS).


## Caso de uso real
Este plugin fue desarrollado para CityMotos con el objetivo de reducir el tiempo de búsqueda de repuestos


## Aprendizajes

Durante el desarrollo de este proyecto trabajé con:

- Hooks de WordPress.
- APIs de WooCommerce.
- AJAX en WordPress.
- Gestión de stock.
- Creación de pedidos programática.
- Arquitectura modular basada en clases.
- Integración entre frontend y backend
- Diseño de herramientas para resolver problemas reales de negocio

## Desafíos técnicos

Algunos desafíos que tuve que resolver:

- Búsquedas rápidas por SKU.
- Integración con inventario WooCommerce.
- Comunicación AJAX entre frontend y backend.
- Diferenciar entre SKU y código de barras para focalizar tablas en DB
- Actualización automática de stock.


## Mejoras futuras
Implementación completa de nonces de seguridad.
Refactorización de scripts inline.
Mayor cobertura de validaciones.
Optimización de experiencia de usuario.
Registro de auditoría de operaciones.

## Estado del proyecto
Proyecto funcional utilizado en entorno real y actualmente en proceso de refactorización y profesionalización.
  
## Capturas

### Punto de venta

<img width="840" height="416" alt="Pantalla de punto de venta" src="https://github.com/user-attachments/assets/8a6449c0-6bbd-4622-80c6-7819ac045224" />


### Buscador SKU

<img width="866" height="481" alt="Pantalla de búsqueda por SKU" src="https://github.com/user-attachments/assets/dbf41808-5341-43e8-851e-6af2303f21a9" />


