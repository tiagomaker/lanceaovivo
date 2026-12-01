import type { CrestShape } from '@/types';

type ShapeSpec = {
    /** Outline in the 40×46 crest viewBox. */
    path: string;
    /** Where the secondary-colour cap ends. */
    band: number;
    /** Baseline of the sigla. */
    textY: number;
};

// Keep the keys in sync with App\Enums\CrestShape.
export const crestShapes: Record<CrestShape, ShapeSpec> = {
    classic: {
        path: 'M20 1.5 37.5 6v16.5c0 11.2-7.4 18.4-17.5 22-10.1-3.6-17.5-10.8-17.5-22V6Z',
        band: 12,
        textY: 31,
    },
    round: {
        path: 'M20 4.5a18.5 18.5 0 1 1 0 37a18.5 18.5 0 1 1 0-37Z',
        band: 14,
        textY: 31.5,
    },
    iberian: {
        path: 'M3 3h34v24a17 17 0 0 1-34 0Z',
        band: 12.5,
        textY: 31,
    },
    hexagon: {
        path: 'M20 2 37.5 12v22L20 44 2.5 34V12Z',
        band: 14,
        textY: 31.5,
    },
    square: {
        path: 'M8 4h24a5 5 0 0 1 5 5v28a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5V9a5 5 0 0 1 5-5Z',
        band: 13,
        textY: 31.5,
    },
    crown: {
        path: 'M2.5 8 9 3l5.5 4L20 2l5.5 5L31 3l6.5 5v14c0 11.5-7.4 18.6-17.5 22.5C9.9 40.6 2.5 33.5 2.5 22Z',
        band: 13,
        textY: 32,
    },
};

export function crestShape(shape: string | null | undefined): ShapeSpec {
    return crestShapes[shape as CrestShape] ?? crestShapes.classic;
}
