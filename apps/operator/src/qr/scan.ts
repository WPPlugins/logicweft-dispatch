/**
 * QR decoding for the handover camera. Uses the browser's BarcodeDetector where it exists (Chrome on Android,
 * which most counter tablets run); elsewhere (Safari, Firefox) it lazy-loads the bundled `qr` decoder
 * (paulmillr/qr, MIT; licence in licenses/qr-MIT.txt), so the fallback costs nothing on tablets that need none.
 */
export interface Detector {
  detect(source: HTMLVideoElement | ImageData): Promise<string | null>;
}

interface NativeDetector {
  detect(source: CanvasImageSource): Promise<{ rawValue: string }[]>;
}

type NativeCtor = new (options: { formats: string[] }) => NativeDetector;

export async function nativeDetector(host: object = globalThis): Promise<Detector | null> {
  const Ctor = (host as { BarcodeDetector?: NativeCtor & { getSupportedFormats?: () => Promise<string[]> } }).BarcodeDetector;
  if (!Ctor) return null;
  try {
    const formats = (await Ctor.getSupportedFormats?.()) ?? ['qr_code'];
    if (!formats.includes('qr_code')) return null;
    const detector = new Ctor({ formats: ['qr_code'] });
    return {
      detect: async (source) => {
        if (!(source instanceof HTMLVideoElement)) return null;
        const codes = await detector.detect(source);
        return codes[0]?.rawValue ?? null;
      },
    };
  } catch {
    return null;
  }
}

export async function fallbackDetector(): Promise<Detector> {
  const { default: decodeQR } = await import('qr/decode.js');
  let canvas: HTMLCanvasElement | null = null;
  let context: CanvasRenderingContext2D | null = null;
  return {
    detect: async (source) => {
      let image: ImageData;
      if (source instanceof HTMLVideoElement) {
        canvas ??= document.createElement('canvas');
        context ??= canvas.getContext('2d', { willReadFrequently: true });
        if (!context || source.videoWidth === 0) return null;
        const scale = Math.min(1, 640 / source.videoWidth);
        canvas.width = Math.round(source.videoWidth * scale);
        canvas.height = Math.round(source.videoHeight * scale);
        context.drawImage(source, 0, 0, canvas.width, canvas.height);
        image = context.getImageData(0, 0, canvas.width, canvas.height);
      } else {
        image = source;
      }
      try {
        return decodeQR({ width: image.width, height: image.height, data: image.data });
      } catch {
        return null;
      }
    },
  };
}

export async function detector(): Promise<Detector> {
  return (await nativeDetector()) ?? fallbackDetector();
}

/**
 * The pickup token in a scanned value: the customer's QR holds `lwdispatch:` and 40 hex characters
 * (Fulfilment\PickupCode). Anything else is not a Dispatch pickup code.
 */
export function pickupToken(raw: string): string | null {
  let value = raw.trim();
  if (value.toLowerCase().startsWith('lwdispatch:')) value = value.slice('lwdispatch:'.length);
  value = value.toLowerCase();
  return /^[0-9a-f]{40}$/.test(value) ? value : null;
}
