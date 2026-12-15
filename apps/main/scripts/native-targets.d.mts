export type NativeTargetName = 'production' | 'staging'
export interface NativeTarget {
  readonly apiBaseUrl: string
  readonly apiHost: string
  readonly firebaseProjectId: string
}
export const NATIVE_TARGETS: Record<NativeTargetName, NativeTarget>
export function otherTarget(name: NativeTargetName): NativeTargetName
