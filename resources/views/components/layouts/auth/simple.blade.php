<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-950 text-white antialiased selection:bg-white selection:text-black">
        <!-- Minimalist Ripple Background -->
        <canvas id="ripple-canvas" class="fixed inset-0 w-full h-full pointer-events-none opacity-80 mix-blend-screen" style="z-index: 0;"></canvas>
        
        <!-- Gradient Overlay (black bottom-left to transparent top-right) -->
        <div class="fixed inset-0 w-full h-full pointer-events-none bg-gradient-to-tr from-black via-black/60 to-transparent" style="z-index: 1;"></div>
        
        <div class="relative z-10 bg-transparent flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center mb-2" wire:navigate>
                    <span class="">
                        <x-brand.logo-icon class="size-8" />
                    </span>
                    <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                </a>
                <div class="flex flex-col gap-6 bg-black/70 rounded-lg p-6">
                    {{ $slot }}
                </div>
            </div>
        </div>
        @if(!request()->hasHeader('X-Livewire-Navigate'))
    @fluxScripts(['nonce' => app('csp-nonce')])
  @endif

        <script @cspNonce>
            // Minimalist Wireframe Globe Logic
            (function initGlobe() {
            const canvas = document.getElementById('ripple-canvas');
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            let width, height;
            
            const resize = () => {
                width = window.innerWidth;
                height = window.innerHeight;
                canvas.width = width;
                canvas.height = height;
            };
            window.addEventListener('resize', resize);
            resize();

            const linesLat = 24;
            const linesLon = 36;
            let rotationY = 0;
            let rotationX = 0.15;
            let rotationZ = (-25 * Math.PI) / 180;
            const rotationSpeed = 0.0004;

            const rotateY = (x, z, angle) => {
                const cosA = Math.cos(angle);
                const sinA = Math.sin(angle);
                return { x: x * cosA - z * sinA, z: x * sinA + z * cosA };
            };

            const rotateX = (y, z, angle) => {
                const cosA = Math.cos(angle);
                const sinA = Math.sin(angle);
                return { y: y * cosA - z * sinA, z: y * sinA + z * cosA };
            };

            const rotateZ = (x, y, angle) => {
                const cosA = Math.cos(angle);
                const sinA = Math.sin(angle);
                return { x: x * cosA - y * sinA, y: x * sinA + y * cosA };
            };

            // Stars
            const numStars = 150;
            const stars = [];
            for (let i = 0; i < numStars; i++) {
                stars.push({
                    x: Math.random(),
                    y: Math.random(),
                    radius: Math.random() * 1.2 + 0.3,
                    alpha: Math.random() * 0.5 + 0.1,
                    twinkleSpeed: (Math.random() * 0.005 + 0.001) * (Math.random() < 0.5 ? 1 : -1)
                });
            }

            const render = () => {
                ctx.clearRect(0, 0, width, height);

                // Draw stars
                stars.forEach(star => {
                    star.alpha += star.twinkleSpeed;
                    if (star.alpha > 0.8 || star.alpha < 0.1) {
                        star.twinkleSpeed *= -1;
                    }
                    ctx.fillStyle = `rgba(255, 255, 255, ${star.alpha})`;
                    ctx.beginPath();
                    ctx.arc(star.x * width, star.y * height, star.radius, 0, Math.PI * 2);
                    ctx.fill();
                });
                
                // Anchor globe center off the bottom-left corner
                const cx = width * 0.20;
                const cy = height * 1.10;
                
                const radius = Math.max(width, height) * 0.60;

                rotationY += rotationSpeed;

                const getPoint = (lat, lon) => {
                let x = Math.cos(lat) * Math.cos(lon);
                let y = Math.sin(lat);
                let z = Math.cos(lat) * Math.sin(lon);
                
                let rot1 = rotateY(x, z, rotationY);
                x = rot1.x;
                z = rot1.z;

                let rot2 = rotateX(y, z, rotationX);
                y = rot2.y;
                z = rot2.z;

                let rot3 = rotateZ(x, y, rotationZ);
                x = rot3.x;
                y = rot3.y;

                return { x, y, z };
                };

                const drawSegment = (p1, p2) => {
                const avgZ = (p1.z + p2.z) / 2;
                // Back-facing segments are dimmer (0.05) than front-facing ones (0.25)
                const alpha = avgZ > 0 ? 0.25 : 0.05; 
                ctx.strokeStyle = `rgba(255, 255, 255, ${alpha})`;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(cx + p1.x * radius, cy + p1.y * radius);
                ctx.lineTo(cx + p2.x * radius, cy + p2.y * radius);
                ctx.stroke();
                };

                // Latitudes
                for (let i = 1; i < linesLat; i++) {
                const lat = (i / linesLat) * Math.PI - Math.PI / 2;
                for (let j = 0; j < 60; j++) {
                    const lon1 = (j / 60) * Math.PI * 2;
                    const lon2 = ((j + 1) / 60) * Math.PI * 2;
                    drawSegment(getPoint(lat, lon1), getPoint(lat, lon2));
                }
                }

                // Longitudes
                for (let i = 0; i < linesLon; i++) {
                const lon = (i / linesLon) * Math.PI * 2;
                for (let j = 0; j < 30; j++) {
                    const lat1 = (j / 30) * Math.PI - Math.PI / 2;
                    const lat2 = ((j + 1) / 30) * Math.PI - Math.PI / 2;
                    drawSegment(getPoint(lat1, lon), getPoint(lat2, lon));
                }
                }

                requestAnimationFrame(render);
            };
            
            render();
            })();
        </script>
    </body>
</html>
