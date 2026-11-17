import { useApi } from '@/composables/useApi'
import type { ApiResponse } from '@/composables/useApi'
import type { AgentConversation, AgentConversationDetail } from '@/types/ai'

/** 小筒会话历史（仅登录用户；匿名调用会得到 401） */
export function useAgentApi() {
  const { get, post } = useApi()

  function listConversations(): Promise<ApiResponse<{ items: AgentConversation[] }>> {
    return get('/agent/conversations.php?action=list')
  }

  function getConversation(id: number): Promise<ApiResponse<AgentConversationDetail>> {
    return get(`/agent/conversations.php?action=get&id=${encodeURIComponent(String(id))}`)
  }

  function deleteConversation(id: number): Promise<ApiResponse<{ deleted: boolean }>> {
    return post('/agent/conversations.php', { action: 'delete', id })
  }

  function renameConversation(id: number, title: string): Promise<ApiResponse> {
    return post('/agent/conversations.php', { action: 'rename', id, title })
  }

  return { listConversations, getConversation, deleteConversation, renameConversation }
}
