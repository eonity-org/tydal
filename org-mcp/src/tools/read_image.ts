import type { Tool } from '@modelcontextprotocol/sdk/types.js';
import { client, apiError } from '../client.js';
import type { AgentResourceView } from '../types.js';

/**
 * A resource's picture, shown to the model instead of named by its address: a
 * file's address opens only with a session, which whoever Claude hands it to
 * doesn't have. Fetched here as the caller, by their own permissions.
 */

/** What fits a tool result once in base64 (Claude Desktop: 1 MB). */
const MAX_BYTES = 716_800;

export const definition: Tool = {
  name: 'read_image',
  description:
    'Look at a TYDAL resource: returns its picture as an image you can see (a photo, or the '
    + 'first page of a PDF), in the largest size that fits. Use it when you need to see the image '
    + 'itself, not only its metadata. File addresses in `get_resource` open only for people signed '
    + 'in to TYDAL. For the text of a document use `list_resource_chunks`.',
  inputSchema: {
    type: 'object',
    required: ['resource_id'],
    properties: {
      resource_id: { type: 'string', description: 'Resource UUID' },
      file_id: { type: 'string', description: 'One file of the resource (from get_resource). By default, the main one.' },
    },
  },
};

export async function handler(args: Record<string, unknown>): Promise<unknown> {
  const { resource_id, file_id } = args as { resource_id: string; file_id?: string };
  try {
    const res = await client.get(`/resources/${resource_id}/agent-view`);
    const resource = res.data?.data?.resource as AgentResourceView | undefined;
    const files = resource?.files ?? [];
    const file = file_id
      ? files.find((f) => f.id === file_id)
      : files.find((f) => f.role === 'canonical') ?? files[0];
    if (!file) return { error: file_id ? 'That file is not in this resource.' : 'This resource has no files.' };

    const sizes = file.conversion_urls ?? {};
    const candidates = [
      ...(file.mime_type.startsWith('image/') ? [file.url] : []),
      ...(file_id ? [] : [resource?.preview_url]),
      sizes.large, sizes.medium, sizes.small, sizes.thumbnail,
    ].filter((url): url is string => !!url);

    for (const url of candidates) {
      const picture = await client.getFile(url, MAX_BYTES);
      if (!picture || !/^image\/(jpeg|png|gif|webp)$/.test(picture.mimeType)) continue;
      return {
        content: [
          { type: 'image', data: picture.data.toString('base64'), mimeType: picture.mimeType },
          { type: 'text', text: JSON.stringify({ resource_id, file_id: file.id, filename: file.filename, bytes: picture.data.length }) },
        ],
      };
    }
    return { error: `"${file.filename}" has no picture to show. Its text, if it has any, is in list_resource_chunks.` };
  } catch (err) {
    return { error: apiError(err) };
  }
}
