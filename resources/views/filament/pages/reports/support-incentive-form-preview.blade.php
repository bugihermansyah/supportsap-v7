<div
    class="space-y-6"
    x-data="{
        printPhotos() {
            const photos = [...$refs.incentivePhotos.querySelectorAll('img')];

            if (! photos.length) {
                return;
            }

            const frame = document.createElement('iframe');
            frame.setAttribute('aria-hidden', 'true');
            frame.style.cssText = 'position:fixed;width:1px;height:1px;left:-10000px;top:0;border:0;';
            document.body.appendChild(frame);

            const printDocument = frame.contentDocument;
            printDocument.open();
            printDocument.write('<!doctype html><html><head><title>Form Support</title><style>@page{size:A4 portrait;margin:0}html,body{margin:0;padding:0}.photo-page{box-sizing:border-box;width:210mm;height:297mm;display:flex;align-items:center;justify-content:center;overflow:hidden;break-after:page;page-break-after:always}.photo-page:last-child{break-after:auto;page-break-after:auto}.photo-page img{display:block;width:100%;height:100%;object-fit:contain}</style></head><body></body></html>');
            printDocument.close();

            photos.forEach((source) => {
                const page = printDocument.createElement('section');
                const image = printDocument.createElement('img');
                page.className = 'photo-page';
                image.src = source.currentSrc || source.src;
                image.alt = source.alt;
                page.appendChild(image);
                printDocument.body.appendChild(page);
            });

            const imagesLoaded = [...printDocument.images].map((image) => image.complete
                ? Promise.resolve()
                : new Promise((resolve) => {
                    image.onload = resolve;
                    image.onerror = resolve;
                }));

            Promise.all(imagesLoaded).then(() => {
                frame.contentWindow.addEventListener('afterprint', () => frame.remove(), { once: true });
                frame.contentWindow.focus();
                frame.contentWindow.print();
            });
        },
    }"
>
    @if ($showPrint ?? false)
        <div class="flex justify-end">
            <button
                type="button"
                x-on:click="printPhotos()"
                class="rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600"
            >
                Cetak semua foto
            </button>
        </div>
    @endif

    <div class="space-y-6" x-ref="incentivePhotos">
        @forelse ($evidenceGroups as $group)
            <section class="space-y-3">
                <header>
                    <h3 class="font-semibold text-gray-950 dark:text-white">{{ $group['location'] }}</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $group['title'] }}</p>
                </header>

                @forelse ($group['mediaItems'] as $media)
                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
                        @if (str_starts_with((string) $media->mime_type, 'image/'))
                            <img
                                src="{{ $media->getUrl() }}"
                                alt="Form Support {{ $loop->iteration }} - {{ $group['location'] }}"
                                class="mx-auto max-h-[70vh] w-auto max-w-full object-contain"
                            >
                        @elseif ($media->mime_type === 'application/pdf')
                            <iframe
                                src="{{ $media->getUrl() }}"
                                title="Form Support - {{ $group['location'] }}"
                                class="h-[70vh] w-full"
                            ></iframe>
                        @else
                            <div class="flex items-center justify-between gap-4 p-4">
                                <span class="min-w-0 truncate text-sm text-gray-700 dark:text-gray-200">{{ $media->file_name }}</span>
                                <a
                                    href="{{ $media->getUrl() }}"
                                    download="{{ $media->file_name }}"
                                    class="shrink-0 text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
                                >
                                    Unduh berkas
                                </a>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Form Support tidak ditemukan untuk laporan ini.</p>
                @endforelse
            </section>
        @empty
            <p class="text-sm text-gray-500">Berkas Form Support tidak ditemukan.</p>
        @endforelse
    </div>
</div>
