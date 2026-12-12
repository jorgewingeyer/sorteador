import * as THREE from 'three';
import { describe, expect, it } from 'vitest';
import { Sparks } from './tres';

describe('Sparks', () => {
    it('adds light without darkening a transparent canvas as they fade', () => {
        const material = new Sparks(4, new THREE.Texture(), 0.1).points
            .material;

        expect(material.blending).toBe(THREE.CustomBlending);
        expect(material.blendEquation).toBe(THREE.AddEquation);
        expect(material.blendSrc).toBe(THREE.SrcAlphaFactor);
        expect(material.blendDst).toBe(THREE.OneFactor);
        expect(material.blendSrcAlpha).toBe(THREE.ZeroFactor);
        expect(material.blendDstAlpha).toBe(THREE.OneFactor);
    });
});
