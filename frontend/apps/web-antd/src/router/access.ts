import type { GenerateMenuAndRoutesOptions } from '@vben/types';
import { generateAccessible } from '@vben/access';

export function generateAccess(options: GenerateMenuAndRoutesOptions) {
  return generateAccessible('frontend', options);
}
