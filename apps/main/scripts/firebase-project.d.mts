export const FIREBASE_FILE: string
export function projectIdFrom(text: string): string | null
export function readProjectId(file: string): string | null
export function checkFirebaseProject(targetName: string, projectId: string | null): string[]
